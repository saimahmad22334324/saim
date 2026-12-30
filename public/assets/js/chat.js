/* =========================================================
   The Helping Hands - "Hope" chat widget
   Talks to /api/chat.php, which streams Server-Sent Events
   from Groq. The API key stays on the server.
   ========================================================= */
(function () {
  'use strict';

  var config = {};
  try {
    config = JSON.parse(document.getElementById('hh-config').textContent || '{}');
  } catch (err) {
    config = {};
  }

  var root = document.getElementById('chat');
  var fab = document.getElementById('chatFab');
  var panel = document.getElementById('chatPanel');
  var closeBtn = document.getElementById('chatClose');
  var log = document.getElementById('chatLog');
  var suggest = document.getElementById('chatSuggest');
  var form = document.getElementById('chatForm');
  var input = document.getElementById('chatInput');
  var sendBtn = document.getElementById('chatSend');
  var badge = document.getElementById('chatBadge');
  var statusBox = document.querySelector('.chat__status');

  if (!root || !fab || !panel || !log || !form || !input) { return; }

  var endpoint = config.chatEndpoint || 'api/chat.php';
  var storageKey = 'hh-chat-history';
  var history = [];
  var isOpen = false;
  var isBusy = false;
  var greeted = false;
  var controller = null;
  var suggestionsUsed = false;

  var SHORT = 'General information only - not medical advice. For anything urgent, please call ' +
    (config.phone || 'the center') + '.';
  var STATUS_IDLE = 'Care assistant &middot; replies instantly';
  var STATUS_BUSY = 'Hope is typing&hellip;';

  /* ---------- micro-animation helpers ----------------------- */
  function setBadge(count) {
    if (!badge) { return; }
    if (count > 0) {
      badge.textContent = String(count);
      badge.hidden = false;
    } else {
      badge.hidden = true;
    }
  }

  function setThinking(on) {
    root.classList.toggle('is-thinking', on);
    if (statusBox) {
      statusBox.innerHTML = '<i aria-hidden="true"></i>' + (on ? STATUS_BUSY : STATUS_IDLE);
    }
    log.setAttribute('aria-busy', on ? 'true' : 'false');
  }

  function ripple() {
    if (!sendBtn) { return; }
    var wave = document.createElement('span');
    wave.className = 'ripple';
    sendBtn.appendChild(wave);
    wave.addEventListener('animationend', function () { wave.remove(); });
  }

  /* ---------- persistence ----------------------------------- */
  function loadHistory() {
    try {
      var saved = JSON.parse(sessionStorage.getItem(storageKey) || '[]');
      if (Array.isArray(saved)) {
        history = saved.filter(function (m) {
          return m && (m.role === 'user' || m.role === 'assistant') && typeof m.content === 'string';
        }).slice(-20);
      }
    } catch (err) {
      history = [];
    }
  }

  function saveHistory() {
    try {
      sessionStorage.setItem(storageKey, JSON.stringify(history.slice(-20)));
    } catch (err) { /* storage may be blocked - ignore */ }
  }

  /* ---------- text helpers ---------------------------------- */
  function escapeHtml(str) {
    return String(str).replace(/[&<>"']/g, function (ch) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
    });
  }

  /** Very small markdown subset: bold, italics, links, bullet lists. */
  function renderMarkdown(raw) {
    var lines = String(raw).split('\n');
    var out = '';
    var list = [];

    function flushList() {
      if (!list.length) { return; }
      out += '<ul>' + list.map(function (item) { return '<li>' + inline(item) + '</li>'; }).join('') + '</ul>';
      list = [];
    }

    function inline(text) {
      var html = escapeHtml(text);
      html = html.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function (m, label, url) {
        var external = /^https?:\/\//i.test(url);
        return '<a href="' + url + '"' + (external ? ' target="_blank" rel="noopener noreferrer"' : '') + '>' +
          label + '</a>';
      });
      html = html.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
      html = html.replace(/(^|[\s(])\*([^*\n]+)\*/g, '$1<em>$2</em>');
      html = html.replace(/`([^`]+)`/g, '<code>$1</code>');
      return html;
    }

    lines.forEach(function (line) {
      var bullet = line.match(/^\s*[-*]\s+(.*)$/);
      if (bullet) {
        list.push(bullet[1]);
        return;
      }
      flushList();
      out += inline(line);
      out += '\n';
    });
    flushList();
    return out.replace(/\n$/, '');
  }

  /* ---------- rendering ------------------------------------- */
  function addMessage(role, content) {
    var wrap = document.createElement('div');
    wrap.className = 'msg ' + (role === 'user' ? 'msg--me' : 'msg--bot');
    var bubble = document.createElement('div');
    bubble.className = 'msg__bubble';
    bubble.innerHTML = role === 'user' ? escapeHtml(content) : renderMarkdown(content);
    wrap.appendChild(bubble);

    if (role === 'assistant') {
      var meta = document.createElement('span');
      meta.className = 'msg__meta';
      meta.textContent = 'Hope · care assistant';
      wrap.appendChild(meta);
    }

    log.appendChild(wrap);
    scrollLog();
    return bubble;
  }

  function addTyping() {
    var wrap = document.createElement('div');
    wrap.className = 'msg msg--bot';
    wrap.setAttribute('data-typing', '1');
    wrap.innerHTML = '<div class="msg__bubble"><span class="typing"><span></span><span></span>' +
      '<span></span></span></div>';
    log.appendChild(wrap);
    scrollLog();
    return wrap;
  }

  function removeNode(node) {
    if (node && node.parentNode) { node.parentNode.removeChild(node); }
  }

  function scrollLog(smooth) {
    if (smooth && typeof log.scrollTo === 'function') {
      log.scrollTo({ top: log.scrollHeight, behavior: 'smooth' });
      return;
    }
    log.scrollTop = log.scrollHeight;
  }

  /* ---------- suggestions ----------------------------------- */
  function renderSuggestions() {
    if (!suggest || suggestionsUsed) { return; }
    var items = Array.isArray(config.quickReplies) ? config.quickReplies : [];
    suggest.innerHTML = '';
    suggest.classList.remove('is-leaving');
    items.forEach(function (text, i) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.textContent = text;
      btn.style.setProperty('--i', i);
      btn.addEventListener('click', function () {
        lockSuggestions();
        send(text);
      });
      suggest.appendChild(btn);
    });
  }

  function lockSuggestions() {
    suggestionsUsed = true;
    if (!suggest || suggest.classList.contains('is-leaving')) { return; }
    suggest.classList.add('is-leaving');
    window.setTimeout(function () {
      if (!suggest) { return; }
      suggest.innerHTML = '';
      suggest.classList.remove('is-leaving');
    }, 340);
  }

  /* ---------- open / close ---------------------------------- */
  function openChat() {
    if (isOpen) { return; }
    isOpen = true;
    root.classList.remove('is-closing');
    panel.hidden = false;
    root.classList.add('is-open');
    fab.setAttribute('aria-expanded', 'true');
    fab.setAttribute('aria-label', 'Close the care assistant');
    setBadge(0);
    try { sessionStorage.setItem('hh-chat-seen', '1'); } catch (err) { /* ignore */ }

    if (!greeted) {
      greeted = true;
      if (history.length) {
        history.forEach(function (m) { addMessage(m.role === 'user' ? 'user' : 'assistant', m.content); });
      } else {
        var typing = addTyping();
        window.setTimeout(function () {
          removeNode(typing);
          var text = config.welcome || 'Welcome to The Helping Hands. How can I help?';
          addMessage('assistant', text);
          history.push({ role: 'assistant', content: text });
          saveHistory();
        }, 520);
      }
      renderSuggestions();
    }

    window.setTimeout(function () { input.focus({ preventScroll: true }); }, 240);
  }

  function closeChat() {
    if (!isOpen) { return; }
    isOpen = false;
    root.classList.remove('is-open');
    root.classList.add('is-closing');
    setThinking(false);
    fab.setAttribute('aria-expanded', 'false');
    fab.setAttribute('aria-label', 'Open the care assistant');
    window.setTimeout(function () {
      panel.hidden = true;
      root.classList.remove('is-closing');
    }, 300);
    fab.focus({ preventScroll: true });
    if (controller) { controller.abort(); }
  }

  fab.addEventListener('click', function () {
    if (isOpen) { closeChat(); } else { openChat(); }
  });
  if (closeBtn) { closeBtn.addEventListener('click', closeChat); }

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && isOpen) { closeChat(); }
  });

  /* any element with [data-chat-open] opens the widget */
  Array.prototype.slice.call(document.querySelectorAll('[data-chat-open]')).forEach(function (btn) {
    btn.addEventListener('click', function () { openChat(); });
  });

  /* ---------- streaming request ----------------------------- */
  function setBusy(busy) {
    isBusy = busy;
    if (sendBtn) {
      sendBtn.disabled = busy;
      sendBtn.classList.toggle('is-busy', busy);
    }
    setThinking(busy);
  }

  function parseEvents(chunk, onEvent) {
    chunk.split('\n\n').forEach(function (block) {
      if (!block.trim()) { return; }
      var event = 'message';
      var data = '';
      block.split('\n').forEach(function (line) {
        if (line.indexOf('event:') === 0) { event = line.slice(6).trim(); }
        else if (line.indexOf('data:') === 0) { data += line.slice(5).trim(); }
      });
      if (!data) { return; }
      var payload = {};
      try { payload = JSON.parse(data); } catch (err) { payload = { raw: data }; }
      onEvent(event, payload);
    });
  }

  /* ---------- appointment UI -------------------------------- */
  function renderSlots(times) {
    if (!times.length) { return; }
    var box = document.createElement('div');
    box.className = 'slot-chips';
    box.setAttribute('role', 'group');
    box.setAttribute('aria-label', 'Free appointment times');

    var caption = document.createElement('span');
    caption.className = 'slot-chips__label';
    caption.textContent = 'Free times';
    box.appendChild(caption);

    times.forEach(function (slot, i) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'slot-chip';
      btn.style.setProperty('--i', i);
      btn.innerHTML = '<strong>' + escapeHtml(slot.time || '') + '</strong>' +
        '<span>' + escapeHtml(slot.day || slot.label || '') + '</span>';

      btn.addEventListener('click', function () {
        Array.prototype.forEach.call(box.querySelectorAll('.slot-chip'), function (other) {
          other.disabled = true;
        });
        btn.classList.add('is-chosen');
        send("I'd like the appointment on " + (slot.label || slot.time) +
          ' - start ' + slot.start);
      });

      box.appendChild(btn);
    });

    log.appendChild(box);
    scrollLog(true);
  }

  function renderBooked(info) {
    var card = document.createElement('div');
    card.className = 'booking-card';
    var emailLine = info.email_sent
      ? 'Confirmation e-mail sent to <strong>' + escapeHtml(info.email || '') + '</strong>'
      : 'The team will confirm by phone';
    card.innerHTML =
      '<span class="booking-card__check" aria-hidden="true">&#10003;</span>' +
      '<div class="booking-card__body">' +
      '<span class="booking-card__label">Appointment confirmed</span>' +
      '<strong>' + escapeHtml(info.when || '') + '</strong>' +
      '<span class="booking-card__meta">Ref ' + escapeHtml(info.reference || '') + ' &middot; ' + emailLine + '</span>' +
      '</div>';
    log.appendChild(card);
    scrollLog(true);
  }

  function send(text) {
    var message = String(text || '').trim();
    if (!message || isBusy) { return; }

    lockSuggestions();
    addMessage('user', message);
    history.push({ role: 'user', content: message });
    saveHistory();

    var typing = addTyping();
    var bubble = null;
    var answer = '';
    var settled = false;
    setBusy(true);

    controller = ('AbortController' in window) ? new AbortController() : null;

    function settle(keepTyping) {
      if (settled) { return; }
      settled = true;
      if (!keepTyping) { removeNode(typing); }
      setBusy(false);
      scrollLog(true);
      if (!isOpen && answer.trim()) { setBadge(1); }
    }

    function handleEvent(event, payload) {
      if (event === 'delta' && payload && typeof payload.text === 'string') {
        if (!bubble) {
          removeNode(typing);
          bubble = addMessage('assistant', '');
          bubble.classList.add('msg__bubble--live');
        }
        answer += payload.text;
        bubble.innerHTML = renderMarkdown(answer);
        bubble.classList.add('msg__bubble--live');
        scrollLog();
        return;
      }

      if (event === 'error') {
        var reason = (payload && payload.message) ? payload.message : 'Something went wrong.';
        var hint = (payload && payload.fallback) ? payload.fallback : SHORT;
        var shown = answer ? answer : (reason + '\n\n' + hint);
        if (bubble) {
          bubble.classList.remove('msg__bubble--live');
          bubble.innerHTML = renderMarkdown(shown);
        } else {
          addMessage('assistant', shown);
        }
        history.push({ role: 'assistant', content: shown });
        saveHistory();
        settle();
        return;
      }

      if (event === 'done') {
        if (bubble) {
          bubble.classList.remove('msg__bubble--live');
          bubble.innerHTML = renderMarkdown(answer);
        }
        if (answer.trim()) {
          history.push({ role: 'assistant', content: answer });
          saveHistory();
        }
        settle();
        return;
      }

      if (event === 'slots' && payload && Array.isArray(payload.times)) {
        renderSlots(payload.times);
        return;
      }

      if (event === 'booked' && payload) {
        renderBooked(payload);
      }
    }

    fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'text/event-stream' },
      body: JSON.stringify({ messages: history.slice(-10) }),
      credentials: 'same-origin',
      signal: controller ? controller.signal : undefined
    })
      .then(function (response) {
        if (!response.ok || !response.body) { throw new Error('bad_response'); }
        var reader = response.body.getReader();
        var decoder = new TextDecoder('utf-8');
        var buffer = '';

        function pump() {
          return reader.read().then(function (result) {
            if (result.done) { handleEvent('done', {}); return; }
            buffer += decoder.decode(result.value, { stream: true });
            var cut = buffer.lastIndexOf('\n\n');
            if (cut !== -1) {
              var ready = buffer.slice(0, cut + 2);
              buffer = buffer.slice(cut + 2);
              parseEvents(ready, handleEvent);
            }
            return pump();
          });
        }
        return pump();
      })
      .catch(function (error) {
        if (error && error.name === 'AbortError') { settle(); return; }
        var fallback = config.fallback || SHORT;
        if (bubble) {
          bubble.innerHTML = renderMarkdown(answer || fallback);
        } else {
          addMessage('assistant', fallback);
        }
        history.push({ role: 'assistant', content: answer || fallback });
        saveHistory();
        settle();
      });
  }

  /* ---------- composer -------------------------------------- */
  function autosize() {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 110) + 'px';
  }

  input.addEventListener('input', autosize);
  input.addEventListener('keydown', function (event) {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      submit();
    }
  });

  function submit() {
    var value = input.value;
    if (!value.trim()) { return; }
    ripple();
    input.value = '';
    autosize();
    send(value);
  }

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    submit();
  });

  /* ---------- boot ------------------------------------------ */
  loadHistory();
  if (!config.chatEnabled) {
    fab.setAttribute('title', 'The assistant is currently offline - please call us');
  }
  var seen = false;
  try { seen = sessionStorage.getItem('hh-chat-seen') === '1'; } catch (err) { seen = false; }
  if (!seen) { setBadge(1); }
  autosize();
})();
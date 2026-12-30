/* =========================================================
   The Helping Hands - public appointment picker
   Talks to /api/booking.php (GET slots, POST book).
   Progressive: if the markup is missing, nothing runs.
   ========================================================= */
(function () {
  'use strict';

  var root = document.querySelector('[data-booking]');
  if (!root) { return; }

  var $ = function (sel, scope) { return (scope || root).querySelector(sel); };
  var daysBox = $('#bookDays');
  var timesBox = $('#bookTimes');
  var hint = $('#bookHint');
  var form = $('#bookForm');
  var chosen = $('#bookChosen');
  var chosenText = $('#bookChosenText');
  var submitBtn = $('#bookSubmit');
  var status = $('#bookStatus');
  var consent = $('#bookConsent');

  var config = window.HH && window.HH.config ? window.HH.config : {};
  var endpoint = config.bookingEndpoint || 'api/booking.php';

  var slots = [];
  var days = [];
  var activeDay = '';
  var picked = '';
  var busy = false;

  /* ---------- helpers --------------------------------------- */
  function setHint(text, bad) {
    if (!hint) { return; }
    hint.textContent = text;
    hint.className = bad ? 'book__hint is-bad' : 'book__hint';
  }

  function setStatus(text, kind) {
    if (!status) { return; }
    status.className = kind ? 'form__status is-' + kind : 'form__status';
    status.textContent = text || '';
  }

  function syncSubmit() {
    if (!submitBtn) { return; }
    var okConsent = !consent || consent.checked;
    submitBtn.disabled = busy || !picked || !okConsent;
  }

  function makeChip(label, cls) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = cls;
    b.textContent = label;
    return b;
  }

  function skeletons() {
    if (!daysBox) { return; }
    daysBox.innerHTML = '';
    for (var i = 0; i < 4; i += 1) {
      var d = document.createElement('span');
      d.className = 'book__skeleton';
      daysBox.appendChild(d);
    }
  }

  function activeDayLabel() {
    for (var i = 0; i < days.length; i += 1) {
      if (days[i].key === activeDay) { return days[i].name; }
    }
    return '';
  }

  /* ---------- rendering ------------------------------------- */
  function renderDays() {
    if (!daysBox) { return; }
    daysBox.innerHTML = '';

    days.forEach(function (day) {
      var b = makeChip(day.name, 'book__day');
      b.setAttribute('data-day', day.key);
      b.setAttribute('aria-pressed', day.key === activeDay ? 'true' : 'false');
      if (day.key === activeDay) { b.classList.add('is-active'); }
      b.addEventListener('click', function () {
        if (activeDay === day.key) { return; }
        activeDay = day.key;
        picked = '';
        if (chosen) { chosen.hidden = true; }
        syncSubmit();
        renderDays();
        renderTimes();
      });
      daysBox.appendChild(b);
    });
  }

  function renderTimes() {
    if (!timesBox) { return; }
    timesBox.innerHTML = '';
    var list = slots.filter(function (s) { return s.day === activeDayLabel(); });

    if (!list.length) {
      setHint('No free times left on that day - please pick another.', true);
      return;
    }

    list.forEach(function (slot) {
      var b = makeChip(slot.time, 'book__time');
      b.setAttribute('data-start', slot.start);
      b.setAttribute('aria-pressed', picked === slot.start ? 'true' : 'false');
      if (picked === slot.start) { b.classList.add('is-active'); }
      b.addEventListener('click', function () {
        picked = slot.start;
        if (chosen && chosenText) {
          chosenText.textContent = slot.label;
          chosen.hidden = false;
        }
        setHint('Tap "Confirm appointment" to finish - we e-mail the details right away.');
        Array.prototype.forEach.call(timesBox.children, function (c) {
          c.classList.toggle('is-active', c === b);
          c.setAttribute('aria-pressed', c === b ? 'true' : 'false');
        });
        syncSubmit();
      });
      timesBox.appendChild(b);
    });

    setHint(picked ? 'Time selected.' : 'Pick a time that suits you.');
  }

  /* ---------- data ------------------------------------------ */
  function load() {
    skeletons();
    if (timesBox) { timesBox.innerHTML = ''; }
    setHint('Loading the free times…');

    fetch(endpoint + '?action=slots&days=14&limit=400', { headers: { Accept: 'application/json' } })
      .then(function (r) {
        return r.json().then(function (j) { return { status: r.status, body: j }; });
      })
      .then(function (res) {
        var body = res.body || {};
        if (!body.ok) { throw new Error(body.message || 'diary unavailable'); }
        slots = body.slots || [];

        days = [];
        slots.forEach(function (s) {
          var known = days.some(function (d) { return d.name === s.day; });
          if (!known) { days.push({ key: s.day, name: s.day }); }
        });

        if (!days.length) {
          if (daysBox) { daysBox.innerHTML = ''; }
          setHint('No online times left right now - please call ' + (config.phone || 'the center') + '.', true);
          return;
        }

        activeDay = days[0].key;
        picked = '';
        renderDays();
        renderTimes();
      })
      .catch(function (err) {
        if (daysBox) { daysBox.innerHTML = ''; }
        setHint('We could not load the diary (' + err.message + '). Please call ' + (config.phone || 'the center') + '.', true);
      });
  }

  /* ---------- submit ---------------------------------------- */
  function clearErrors() {
    Array.prototype.forEach.call(form.querySelectorAll('.field'), function (f) {
      f.classList.remove('has-error');
    });
    Array.prototype.forEach.call(form.querySelectorAll('[data-error-for]'), function (s) {
      s.textContent = '';
    });
  }

  function fieldError(key, message) {
    var holder = form.querySelector('[data-error-for="' + key + '"]');
    if (holder) { holder.textContent = message; }
    var input = form.querySelector('[name="' + key + '"]');
    var wrap = input ? input.closest('.field') : null;
    if (wrap) { wrap.classList.add('has-error'); }
  }

  function label(btn, text) {
    if (!btn) { return; }
    var span = btn.querySelector('span');
    if (span) { span.textContent = text; }
  }

  if (form) {
    if (consent) { consent.addEventListener('change', syncSubmit); }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (busy) { return; }

      clearErrors();
      setStatus('');

      if (!picked) {
        setHint('Choose a time first.', true);
        return;
      }

      var data = new FormData(form);
      var payload = {
        token: (data.get('token') || '').toString(),
        start: picked,
        name: (data.get('name') || '').toString().trim(),
        email: (data.get('email') || '').toString().trim(),
        phone: (data.get('phone') || '').toString().trim(),
        topic: (data.get('topic') || '').toString(),
        notes: (data.get('notes') || '').toString(),
        website: (data.get('website') || '').toString()
      };

      var bad = false;
      if (payload.name.length < 2) {
        fieldError('name', 'Please tell us your name.');
        bad = true;
      }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(payload.email)) {
        fieldError('email', 'Please add a valid e-mail - the confirmation goes there.');
        bad = true;
      }
      if (payload.phone.replace(/\D/g, '').length < 9) {
        fieldError('phone', 'Please add a phone number we can reach.');
        bad = true;
      }
      if (consent && !consent.checked) {
        var holder = form.querySelector('[data-error-for="consent"]');
        if (holder) { holder.textContent = 'Please tick this so we may contact you.'; }
        bad = true;
      }
      if (bad) {
        setStatus('Please check the highlighted fields.', 'bad');
        return;
      }

      busy = true;
      syncSubmit();
      label(submitBtn, 'Booking…');
      setStatus('Reserving your time…');

      fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload)
      })
        .then(function (r) {
          return r.json().then(function (j) { return { status: r.status, body: j }; });
        })
        .then(function (res) {
          var body = res.body || {};
          if (res.status === 200 && body.ok) {
            setStatus(body.message, 'ok');
            form.reset();
            if (chosen) { chosen.hidden = true; }
            picked = '';
            if (consent) { consent.checked = false; }
            load();
            return;
          }
          setStatus(body.message || 'That time is not available.', 'bad');
          if (body.error === 'slot_unavailable') { load(); }
        })
        .catch(function () {
          setStatus('We could not reach the server. Please call ' + (config.phone || 'the center') + '.', 'bad');
        })
        .then(function () {
          busy = false;
          label(submitBtn, 'Confirm appointment');
          syncSubmit();
        });
    });
  }

  syncSubmit();

  /* Lazy: only fetch the diary once the section is near the viewport. */
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      if (entries.some(function (en) { return en.isIntersecting; })) {
        io.disconnect();
        load();
      }
    }, { rootMargin: '500px 0px' });
    io.observe(root);
  } else {
    load();
  }
})();
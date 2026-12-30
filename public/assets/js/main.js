/* =========================================================
   The Helping Hands - site interactions
   Vanilla JS, no dependencies. Everything is progressive:
   if a block of markup is missing, its initialiser exits.
   ========================================================= */
(function () {
  'use strict';

  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(sel));
  };
  var clamp = function (v, min, max) { return Math.min(max, Math.max(min, v)); };

  /* ---------- config ---------------------------------------- */
  var config = {};
  try {
    config = JSON.parse($('#hh-config').textContent || '{}');
  } catch (err) {
    config = {};
  }
  window.HH = window.HH || {};
  window.HH.config = config;

  /* ---------- loader ---------------------------------------- */
  var loader = $('#loader');
  var loaderBar = $('#loaderBar');
  var progress = 0;
  var progressTimer = null;

  function runLoader() {
    if (!loader) { return; }
    progressTimer = window.setInterval(function () {
      progress = Math.min(96, progress + Math.random() * 12 + 4);
      if (loaderBar) { loaderBar.style.width = progress + '%'; }
    }, 180);
    window.setTimeout(finishLoader, 900);
  }

  function finishLoader() {
    if (!loader || loader.classList.contains('is-done')) { return; }
    window.clearInterval(progressTimer);
    if (loaderBar) { loaderBar.style.width = '100%'; }
    window.setTimeout(function () {
      loader.classList.add('is-done');
      document.body.classList.add('is-ready');
      startHero();
    }, 320);
  }

  if (document.readyState === 'complete') {
    runLoader();
  } else {
    window.addEventListener('load', runLoader);
    window.setTimeout(finishLoader, 3200); /* never trap the visitor behind the loader */
  }

  /* ---------- stagger delays -------------------------------- */
  $$('[data-delay]').forEach(function (el) {
    el.style.setProperty('--delay', el.getAttribute('data-delay'));
  });

  /* ---------- split headings into masked words -------------- */
  function escapeHtml(str) {
    return String(str).replace(/[&<>"']/g, function (ch) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
    });
  }

  function wordMarkup(content, i, raw) {
    var inner = raw ? content : escapeHtml(content);
    return '<span class="word"><span class="word__in" style="--i:' + i + '">' + inner + '</span></span>';
  }

  var splitTargets = $$('[data-split]');
  splitTargets.forEach(function (el) {
    var index = 0;
    var html = '';
    Array.prototype.slice.call(el.childNodes).forEach(function (node) {
      if (node.nodeType === 3) {
        node.textContent.split(/(\s+)/).forEach(function (part) {
          if (!part) { return; }
          if (/^\s+$/.test(part)) { html += ' '; return; }
          html += wordMarkup(part, index++);
        });
      } else if (node.nodeType === 1) {
        if (node.classList.contains('line')) {
          var lineHtml = '';
          Array.prototype.slice.call(node.childNodes).forEach(function (child) {
            if (child.nodeType === 3) {
              child.textContent.split(/(\s+)/).forEach(function (part) {
                if (!part) { return; }
                if (/^\s+$/.test(part)) { lineHtml += ' '; return; }
                lineHtml += wordMarkup(part, index++);
              });
            } else if (child.nodeType === 1) {
              lineHtml += wordMarkup(child.outerHTML, index++, true);
            }
          });
          html += '<span class="line">' + lineHtml + '</span>';
        } else {
          html += wordMarkup(node.outerHTML, index++, true);
        }
      }
    });
    el.innerHTML = html;
  });

  function startHero() {
    if (reduced) {
      splitTargets.forEach(function (el) { el.classList.add('is-in'); });
      $$('[data-reveal]').forEach(function (el) { el.classList.add('is-in'); });
      return;
    }
    var hero = $('.hero');
    if (!hero) { return; }
    $$('[data-split], [data-reveal]', hero).forEach(function (el, i) {
      window.setTimeout(function () { el.classList.add('is-in'); }, i * 60);
    });
  }
/* ---------- reveal on scroll ------------------------------ */
  var revealEls = $$('[data-reveal], [data-split]');
  if ('IntersectionObserver' in window && !reduced) {
    var revealObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) { return; }
        entry.target.classList.add('is-in');
        revealObserver.unobserve(entry.target);
      });
    }, { rootMargin: '0px 0px -12% 0px', threshold: 0.12 });
    revealEls.forEach(function (el) { revealObserver.observe(el); });
  } else {
    revealEls.forEach(function (el) { el.classList.add('is-in'); });
  }

  /* ---------- animated counters ----------------------------- */
  var counters = $$('[data-count]');
  if (counters.length) {
    var countObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) { return; }
        var el = entry.target;
        var target = parseInt(el.getAttribute('data-count'), 10) || 0;
        if (reduced) {
          el.textContent = String(target);
        } else {
          var start = performance.now();
          (function tick(now) {
            var p = clamp((now - start) / 1400, 0, 1);
            el.textContent = String(Math.round(target * (1 - Math.pow(1 - p, 3))));
            if (p < 1) { window.requestAnimationFrame(tick); }
          })(start);
        }
        countObserver.unobserve(el);
      });
    }, { threshold: 0.5 });
    counters.forEach(function (el) { countObserver.observe(el); });
  }

  /* ---------- sticky nav, progress, active link ------------- */
  var nav = $('#siteNav');
  var bar = $('#scrollProgress');
  var topBtn = $('#toTop');
  var sections = $$('main section[id], footer[id]');
  var navLinks = $$('[data-navlink]');

  var parallaxEls = $$('[data-parallax]');
  var timeline = $('[data-timeline]');
  var timelineFill = $('#timelineFill');
  var steps = timeline ? $$('.step', timeline) : [];

  function animateParallax(y) {
    if (reduced || !parallaxEls.length) { return; }
    parallaxEls.forEach(function (el) {
      var speed = parseFloat(el.getAttribute('data-parallax')) || 0;
      el.style.transform = 'translate3d(0,' + (y * speed).toFixed(2) + 'px,0)';
    });
  }

  function updateTimeline() {
    if (!timeline || !timelineFill) { return; }
    var rect = timeline.getBoundingClientRect();
    var viewport = window.innerHeight;
    var passed = clamp((viewport * 0.72 - rect.top) / (rect.height + viewport * 0.4), 0, 1);
    timelineFill.style.transform = 'scaleY(' + passed.toFixed(3) + ')';
    steps.forEach(function (step) {
      step.classList.toggle('is-live', step.getBoundingClientRect().top < viewport * 0.72);
    });
  }

  function onScroll() {
    var y = window.scrollY || window.pageYOffset;
    var h = document.documentElement.scrollHeight - window.innerHeight;
    if (nav) { nav.classList.toggle('is-stuck', y > 24); }
    if (bar) { bar.style.width = (h > 0 ? clamp(y / h, 0, 1) * 100 : 0) + '%'; }
    if (topBtn) { topBtn.classList.toggle('is-visible', y > 600); }
    animateParallax(y);
    updateTimeline();
  }

  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll);

  if ('IntersectionObserver' in window && navLinks.length) {
    var linkObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) { return; }
        var id = '#' + entry.target.id;
        navLinks.forEach(function (link) {
          link.classList.toggle('is-active', link.getAttribute('href') === id);
        });
      });
    }, { rootMargin: '-45% 0px -50% 0px' });
    sections.forEach(function (section) { linkObserver.observe(section); });
  }

  /* ---------- mobile menu ----------------------------------- */
  var burger = $('#burger');
  var menu = $('#mobileMenu');
  var menuClose = $('#menuClose');

  function setMenu(open) {
    if (!menu) { return; }
    menu.classList.toggle('is-open', open);
    menu.setAttribute('aria-hidden', open ? 'false' : 'true');
    if (burger) { burger.setAttribute('aria-expanded', open ? 'true' : 'false'); }
    document.body.classList.toggle('is-locked', open);
    if (open) {
      var first = $('.mobile-menu__links a', menu);
      if (first) { first.focus({ preventScroll: true }); }
    } else if (burger) {
      burger.focus({ preventScroll: true });
    }
  }

  if (burger) { burger.addEventListener('click', function () { setMenu(true); }); }
  if (menuClose) { menuClose.addEventListener('click', function () { setMenu(false); }); }
  if (menu) {
    $$('.mobile-menu__links a, .mobile-menu__foot a, .mobile-menu__foot button', menu).forEach(function (el) {
      el.addEventListener('click', function () { setMenu(false); });
    });
  }
/* ---------- lightbox -------------------------------------- */
  var lightbox = $('#lightbox');
  var lbImg = $('#lightboxImg');
  var lbCap = $('#lightboxCap');
  var shots = $$('[data-lightbox]');
  var lbIndex = 0;
  var lastFocus = null;

  function openLightbox(i) {
    if (!lightbox || !shots.length) { return; }
    lbIndex = (i + shots.length) % shots.length;
    var trigger = shots[lbIndex];
    if (lbImg) {
      lbImg.src = trigger.getAttribute('data-src');
      lbImg.alt = trigger.getAttribute('data-alt') || 'Facility photo';
    }
    if (lbCap) { lbCap.textContent = (lbIndex + 1) + ' / ' + shots.length; }
    var wasHidden = lightbox.hidden;
    if (wasHidden) { lastFocus = document.activeElement; }
    lightbox.hidden = false;
    window.requestAnimationFrame(function () { lightbox.classList.add('is-open'); });
    document.body.classList.add('is-locked');
    if (wasHidden) {
      var closeBtn = $('[data-lb-close]', lightbox);
      if (closeBtn) { closeBtn.focus({ preventScroll: true }); }
    }
  }

  function closeLightbox() {
    if (!lightbox) { return; }
    lightbox.classList.remove('is-open');
    document.body.classList.remove('is-locked');
    window.setTimeout(function () { lightbox.hidden = true; }, 320);
    if (lastFocus) { lastFocus.focus({ preventScroll: true }); }
  }

  shots.forEach(function (shot, i) {
    shot.addEventListener('click', function () { openLightbox(i); });
  });

  if (lightbox) {
    var closer = $('[data-lb-close]', lightbox);
    var prevBtn = $('[data-lb-prev]', lightbox);
    var nextBtn = $('[data-lb-next]', lightbox);
    if (closer) { closer.addEventListener('click', closeLightbox); }
    if (prevBtn) { prevBtn.addEventListener('click', function () { openLightbox(lbIndex - 1); }); }
    if (nextBtn) { nextBtn.addEventListener('click', function () { openLightbox(lbIndex + 1); }); }
    lightbox.addEventListener('click', function (event) {
      if (event.target === lightbox) { closeLightbox(); }
    });
  }

  /* ---------- accordion ------------------------------------- */
  $$('[data-accordion]').forEach(function (group) {
    var buttons = $$('.acc__btn', group);
    buttons.forEach(function (btn) {
      var panel = document.getElementById(btn.getAttribute('aria-controls'));
      if (panel) { panel.style.height = '0px'; }
      btn.addEventListener('click', function () {
        var isOpen = btn.getAttribute('aria-expanded') === 'true';
        buttons.forEach(function (other) {
          var otherPanel = document.getElementById(other.getAttribute('aria-controls'));
          other.setAttribute('aria-expanded', 'false');
          if (otherPanel) { otherPanel.style.height = '0px'; }
        });
        if (isOpen) { return; }
        btn.setAttribute('aria-expanded', 'true');
        if (panel) { panel.style.height = panel.scrollHeight + 'px'; }
      });
    });
  });

  /* ---------- keyboard -------------------------------------- */
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      if (menu && menu.classList.contains('is-open')) { setMenu(false); }
      if (lightbox && !lightbox.hidden) { closeLightbox(); }
    }
    if (lightbox && !lightbox.hidden) {
      if (event.key === 'ArrowLeft') { openLightbox(lbIndex - 1); }
      if (event.key === 'ArrowRight') { openLightbox(lbIndex + 1); }
    }
  });

  /* ---------- spotlight hover ------------------------------- */
  $$('[data-spotlight], .btn').forEach(function (card) {
    card.addEventListener('pointermove', function (event) {
      var rect = card.getBoundingClientRect();
      card.style.setProperty('--mx', (event.clientX - rect.left) + 'px');
      card.style.setProperty('--my', (event.clientY - rect.top) + 'px');
    });
  });

  /* ---------- subtle tilt ----------------------------------- */
  if (!reduced && window.matchMedia('(hover: hover)').matches) {
    $$('[data-tilt]').forEach(function (el) {
      el.addEventListener('pointermove', function (event) {
        var rect = el.getBoundingClientRect();
        var px = (event.clientX - rect.left) / rect.width - 0.5;
        var py = (event.clientY - rect.top) / rect.height - 0.5;
        el.style.transform = 'perspective(1200px) rotateX(' + (-py * 3.2).toFixed(2) +
          'deg) rotateY(' + (px * 3.2).toFixed(2) + 'deg)';
      });
      el.addEventListener('pointerleave', function () { el.style.transform = ''; });
    });
  }
/* ---------- custom cursor --------------------------------- */
  var dot = $('#cursorDot');
  var ring = $('#cursorRing');
  if (dot && ring && !reduced && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    var ringX = 0, ringY = 0, running = false;
    document.body.classList.add('cursor-on');
    document.addEventListener('pointermove', function (event) {
      dot.style.transform = 'translate(' + event.clientX + 'px,' + event.clientY + 'px) translate(-50%,-50%)';
      if (!running) {
        running = true;
        ringX = event.clientX;
        ringY = event.clientY;
        (function loop() {
          ringX += (event.clientX - ringX) * 0.16;
          ringY += (event.clientY - ringY) * 0.16;
          ring.style.transform = 'translate(' + ringX.toFixed(1) + 'px,' + ringY.toFixed(1) +
            'px) translate(-50%,-50%)';
          window.requestAnimationFrame(loop);
        })();
      }
    }, { passive: true });
    $$('a, button, [data-tilt], .shot').forEach(function (el) {
      el.addEventListener('pointerenter', function () { document.body.classList.add('cursor-hot'); });
      el.addEventListener('pointerleave', function () { document.body.classList.remove('cursor-hot'); });
    });
  }

  /* ---------- back to top ----------------------------------- */
  if (topBtn) {
    topBtn.addEventListener('click', function () {
      window.scrollTo({ top: 0, behavior: reduced ? 'auto' : 'smooth' });
    });
  }

  /* ---------- smooth anchor offset -------------------------- */
  $$('a[href^="#"]').forEach(function (link) {
    link.addEventListener('click', function (event) {
      var id = link.getAttribute('href');
      if (!id || id === '#' || id.length < 2) { return; }
      var target = document.querySelector(id);
      if (!target) { return; }
      event.preventDefault();
      var navH = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--nav-h'), 10) || 84;
      window.scrollTo({
        top: target.getBoundingClientRect().top + window.scrollY - navH - 12,
        behavior: reduced ? 'auto' : 'smooth'
      });
      history.replaceState(null, '', id);
    });
  });

  /* ---------- contact form ---------------------------------- */
  var form = $('#contactForm');
  if (form) {
    var status = $('#formStatus');
    var submitBtn = $('#contactSubmit');

    function clearErrors() {
      $$('.field', form).forEach(function (field) { field.classList.remove('has-error'); });
      $$('.field__error', form).forEach(function (el) { el.textContent = ''; });
    }

    function showErrors(errors) {
      Object.keys(errors || {}).forEach(function (key) {
        var holder = $('[data-error-for="' + key + '"]', form);
        if (!holder) { return; }
        holder.textContent = errors[key];
        var field = holder.closest('.field');
        if (field) { field.classList.add('has-error'); }
      });
    }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      clearErrors();
      if (status) { status.className = 'form__status'; status.textContent = ''; }

      var data = {};
      new FormData(form).forEach(function (value, key) { data[key] = value; });
      var endpoint = form.getAttribute('action') || config.contactEndpoint || 'api/contact.php';
      if (submitBtn) { submitBtn.disabled = true; }

      fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(data),
        credentials: 'same-origin'
      })
        .then(function (res) {
          return res.json().catch(function () {
            return { ok: false, message: 'Unexpected response from the server.' };
          });
        })
        .then(function (json) {
          if (json.ok) {
            if (status) {
              status.className = 'form__status is-ok';
              status.textContent = json.message || 'Thank you, your message has been received.';
            }
            form.reset();
          } else {
            if (status) {
              status.className = 'form__status is-bad';
              status.textContent = json.message || 'Something went wrong. Please try again or call us.';
            }
            showErrors(json.errors);
            var firstError = $('.field.has-error input, .field.has-error textarea, .field.has-error select', form);
            if (firstError) { firstError.focus(); }
          }
        })
        .catch(function () {
          if (status) {
            status.className = 'form__status is-bad';
            status.textContent = 'We could not reach the server. Please call ' + (config.phone || 'the center') + '.';
          }
        })
        .then(function () {
          if (submitBtn) { submitBtn.disabled = false; }
        });
    });
  }

  onScroll();
  updateTimeline();
})();
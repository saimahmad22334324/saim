<?php
declare(strict_types=1);
?>
<section class="cta-band" aria-labelledby="ctaTitle">
  <div class="container cta-band__inner">
    <p class="eyebrow" data-reveal>Hope today. A healthier tomorrow.</p>
    <h2 id="ctaTitle" class="cta-band__title" data-split>Taking the first step is the hardest - and the bravest</h2>
    <div class="cta-band__actions" data-reveal data-delay="80">
      <button class="btn btn--gold btn--lg" type="button" data-chat-open>Talk to Hope <?= icon('chat') ?></button>
      <a class="btn btn--outline btn--lg" href="<?= e(tel_href(Content::PHONES[0])) ?>"><?= icon('phone') ?> <?= e(Content::PHONES[0]) ?></a>
    </div>
  </div>
  <div class="cta-band__rings" aria-hidden="true"><span></span><span></span><span></span></div>
</section>

<footer class="footer" id="footer">
  <div class="container">
    <div class="footer__top">
      <div class="footer__brand">
        <a class="footer__logo" href="#top" aria-label="<?= e(Content::NAME) ?> home">
          <img src="<?= e(asset('img/logo.svg')) ?>" width="1536" height="1024" loading="lazy"
               alt="<?= e(Content::NAME) ?> <?= e(Content::SUFFIX) ?> - Together for a Better Tomorrow">
        </a>
        <p class="footer__tagline"><?= e(Content::TAGLINE) ?> Rediscover the joy of life.</p>
        <div class="footer__phones">
          <?php foreach (Content::PHONES as $phone): ?>
            <a href="<?= e(tel_href($phone)) ?>"><?= icon('phone', 'ic ic-xs') ?><?= e($phone) ?></a>
          <?php endforeach; ?>
        </div>
      </div>

      <nav class="footer__col" aria-label="Footer navigation">
        <h3>Explore</h3>
        <?php foreach (Content::navigation() as [$href, $label]): ?>
          <a href="<?= e($href) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>

      <div class="footer__col">
        <h3>Services</h3>
        <?php foreach (Content::services() as $service): ?>
          <a href="#services"><?= e($service['title']) ?></a>
        <?php endforeach; ?>
      </div>

      <div class="footer__col footer__col--wide">
        <h3>Visit</h3>
        <p><?= e(Content::ADDRESS) ?></p>
        <p class="muted"><?= e(Content::CITY) ?></p>
        <a class="footer__map" href="https://www.google.com/maps/search/?api=1&query=<?= urlencode(Content::ADDRESS . ', Karachi') ?>"
           target="_blank" rel="noopener noreferrer">Open in maps <?= icon('arrow', 'ic ic-xs') ?></a>
      </div>
    </div>

    <div class="footer__bottom">
      <p>&copy; <?= date('Y') ?> <?= e(Content::NAME) ?> <?= e(Content::SUFFIX) ?>. All rights reserved.</p>
      <p class="footer__disclaimer">
        This website is for general information and does not replace professional medical advice,
        diagnosis or treatment.
      </p>
      <button class="to-top" type="button" id="toTop" aria-label="Back to top"><?= icon('arrow-down') ?></button>
    </div>
  </div>
</footer>

<!-- lightbox -->
<div class="lightbox" id="lightbox" role="dialog" aria-modal="true" aria-label="Photo viewer" hidden>
  <button class="lightbox__close" type="button" data-lb-close aria-label="Close viewer"><?= icon('close') ?></button>
  <button class="lightbox__nav lightbox__nav--prev" type="button" data-lb-prev aria-label="Previous photo"><?= icon('arrow') ?></button>
  <figure class="lightbox__figure">
    <img id="lightboxImg" src="" alt="">
    <figcaption id="lightboxCap"></figcaption>
  </figure>
  <button class="lightbox__nav lightbox__nav--next" type="button" data-lb-next aria-label="Next photo"><?= icon('arrow') ?></button>
</div>

<!-- chatbot widget -->
<div class="chat" id="chat">
  <button class="chat__fab" type="button" id="chatFab" aria-expanded="false" aria-controls="chatPanel"
          aria-label="Open the care assistant">
    <span class="chat__fab-pulse" aria-hidden="true"></span>
    <span class="chat__fab-icon"><?= icon('chat') ?></span>
    <span class="chat__fab-close"><?= icon('close') ?></span>
    <span class="chat__fab-label">Ask Hope</span>
    <span class="chat__fab-badge" id="chatBadge" hidden>1</span>
  </button>

  <section class="chat__panel" id="chatPanel" role="dialog" aria-modal="false" aria-labelledby="chatTitle" hidden>
    <header class="chat__head">
      <span class="chat__avatar" aria-hidden="true">
        <img src="<?= e(asset('img/logo-badge.svg')) ?>" alt="" width="580" height="606" loading="lazy">
      </span>
      <div class="chat__who">
        <strong id="chatTitle">Hope</strong>
        <span class="chat__status"><i aria-hidden="true"></i>Care assistant &middot; replies instantly</span>
      </div>
      <button class="icon-btn chat__close" type="button" id="chatClose" aria-label="Close chat"><?= icon('close') ?></button>
    </header>

    <div class="chat__log" id="chatLog" aria-live="polite" aria-atomic="false"></div>

    <div class="chat__suggest" id="chatSuggest" aria-label="Suggested questions"></div>

    <form class="chat__form" id="chatForm" autocomplete="off">
      <label class="sr-only" for="chatInput">Message to Hope</label>
      <textarea id="chatInput" rows="1" maxlength="600" placeholder="Ask about services, facilities, or how to begin..."
                aria-describedby="chatNote"></textarea>
      <button class="chat__send" type="submit" id="chatSend" aria-label="Send message"><?= icon('send') ?></button>
    </form>

    <p class="chat__note" id="chatNote">
      General information only - not medical advice. Emergencies:
      <a href="<?= e(tel_href(Content::PHONES[0])) ?>"><?= e(Content::PHONES[0]) ?></a>
    </p>
  </section>
</div>

<script id="hh-config" type="application/json">
<?= json_encode([
    'chatEndpoint' => url('api/chat.php'),
    'contactEndpoint' => url('api/contact.php'),
    'bookingEndpoint' => url('api/booking.php'),
    'csrf' => csrf_token(),
    'booking' => Booking::isEnabled(),
    'welcome' => Knowledge::welcome(),
    'quickReplies' => Knowledge::quickReplies(),
    'fallback' => Knowledge::fallback(),
    'phone' => Content::PHONES[0],
    'chatEnabled' => CHAT_ENABLED,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>
</script>
<noscript>
  <p class="noscript">JavaScript is off, so the assistant is unavailable. Please call
    <?= e(implode(' or ', Content::PHONES)) ?> - we are happy to help.</p>
</noscript>
<script src="<?= e(asset('js/main.js')) ?>" defer></script>
<script src="<?= e(asset('js/booking.js')) ?>" defer></script>
<script src="<?= e(asset('js/chat.js')) ?>" defer></script>
</body>
</html>
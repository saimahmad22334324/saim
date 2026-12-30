<?php
declare(strict_types=1);
?>
<header class="nav" id="siteNav">
  <div class="nav__inner">
    <a class="brand" href="#top" aria-label="<?= e(Content::NAME) ?> home">
      <span class="brand__mark" aria-hidden="true">
        <img src="<?= e(asset('img/logo-mark.svg')) ?>" alt="" width="1060" height="700" fetchpriority="high">
      </span>
      <span class="brand__text">
        <strong>The Helping Hands</strong>
        <em>Rehabilitation Center</em>
      </span>
    </a>

    <nav class="nav__links" aria-label="Primary">
      <?php foreach (Content::navigation() as [$href, $label]): ?>
        <a href="<?= e($href) ?>" data-navlink><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>

    <div class="nav__actions">
      <a class="btn btn--ghost nav__call" href="<?= e(tel_href(Content::PHONES[0])) ?>">
        <?= icon('phone') ?><span><?= e(Content::PHONES[0]) ?></span>
      </a>
      <button class="btn btn--dark" type="button" data-chat-open>
        <span>Talk to us</span><?= icon('arrow') ?>
      </button>
      <button class="nav__burger" type="button" id="burger" aria-label="Open menu" aria-expanded="false" aria-controls="mobileMenu">
        <?= icon('menu') ?>
      </button>
    </div>
  </div>
</header>

<div class="mobile-menu" id="mobileMenu" aria-hidden="true">
  <div class="mobile-menu__panel">
    <div class="mobile-menu__top">
      <span class="mobile-menu__brand">
        <span class="mobile-menu__plate">
          <img src="<?= e(asset('img/logo-mark.svg')) ?>" alt="" width="1060" height="700">
        </span>
        <span class="eyebrow">Menu</span>
      </span>
      <button class="icon-btn" type="button" id="menuClose" aria-label="Close menu"><?= icon('close') ?></button>
    </div>
    <nav class="mobile-menu__links" aria-label="Mobile">
      <?php foreach (Content::navigation() as $i => [$href, $label]): ?>
        <a href="<?= e($href) ?>" style="--i:<?= $i ?>"><span><?= e($label) ?></span><?= icon('arrow') ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="mobile-menu__foot">
      <a class="btn btn--light btn--wide" href="<?= e(tel_href(Content::PHONES[0])) ?>"><?= icon('phone') ?> <?= e(Content::PHONES[0]) ?></a>
      <button class="btn btn--gold btn--wide" type="button" data-chat-open>Start a conversation <?= icon('arrow') ?></button>
      <p class="muted"><?= e(Content::ADDRESS) ?></p>
    </div>
  </div>
</div>
<?php
declare(strict_types=1);
?>
<main id="main">
<section class="hero" id="top">
  <div class="hero__bg" aria-hidden="true">
    <span class="blob blob--1" data-parallax="0.06"></span>
    <span class="blob blob--2" data-parallax="-0.04"></span>
    <span class="blob blob--3" data-parallax="0.03"></span>
    <span class="hero__grid"></span>
  </div>

  <div class="container hero__inner">
    <div class="hero__copy">
      <p class="eyebrow" data-reveal>
        <span class="dot"></span><?= e(Content::CITY) ?> &middot; <?= e(Content::SUFFIX) ?>
      </p>

      <h1 class="hero__title" data-split>
        <span class="line">Rediscover</span>
        <span class="line">the <em>joy</em> of</span>
        <span class="line">life<span class="hero__dot">.</span></span>
      </h1>

      <p class="hero__lead" data-reveal data-delay="120">
        Professional addiction treatment and rehabilitation, built around the person -
        not the diagnosis. Compassionate care, professional guidance and psychological
        support, right here in Karachi.
      </p>

      <div class="hero__cta" data-reveal data-delay="200">
        <button class="btn btn--gold btn--lg" type="button" data-chat-open>
          <span>Start a conversation</span><?= icon('chat') ?>
        </button>
        <a class="btn btn--outline btn--lg" href="<?= e(tel_href(Content::PHONES[0])) ?>">
          <?= icon('phone') ?><span><?= e(Content::PHONES[0]) ?></span>
        </a>
      </div>

      <ul class="hero__chips" data-reveal data-delay="280">
        <?php foreach (Content::heroChips() as $chip): ?>
          <li><?= icon('check', 'ic ic-xs') ?><?= e($chip) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="hero__visual" data-reveal data-delay="120">
      <figure class="hero__photo" data-parallax="-0.05" data-tilt>
        <img src="<?= e(asset('img/hero.jpg')) ?>" width="1452" height="1083"
             alt="The Helping Hands rehabilitation center in Karachi" fetchpriority="high">
        <figcaption>
          <span class="hero__photo-dot"></span>
          <?= e(Content::TAGLINE) ?>
        </figcaption>
      </figure>

      <div class="float-card float-card--care" data-parallax="0.08">
        <span class="float-card__icon"><?= icon('heart') ?></span>
        <div>
          <strong>Care that starts with listening</strong>
          <span>Assessment first, then an individual plan.</span>
        </div>
      </div>

      <div class="float-card float-card--stat" data-parallax="-0.09">
        <strong>12</strong>
        <span>facility amenities &middot; rooms, meals, medical care</span>
      </div>

      <div class="hero__seal" aria-hidden="true">
        <svg viewBox="0 0 120 120">
          <defs>
            <path id="sealPath" d="M60,60 m-44,0 a44,44 0 1,1 88,0 a44,44 0 1,1 -88,0"/>
          </defs>
          <circle cx="60" cy="60" r="52" fill="none" stroke="rgba(201,163,78,.35)" stroke-width="1"/>
          <text class="seal-text">
            <textPath href="#sealPath">HOPE &middot; HEALING &middot; RECOVERY &middot; </textPath>
          </text>
          <text class="seal-core" x="60" y="66" text-anchor="middle">HH</text>
        </svg>
      </div>
    </div>
  </div>

  <div class="hero__foot container" data-reveal data-delay="360">
    <div class="hero__trust">
      <span class="hero__trust-label">Our promise</span>
      <p>Confidential, respectful and professional care for individuals and families.</p>
    </div>
    <a class="scroll-cue" href="#about">
      <span class="scroll-cue__line"></span>
      <span>Scroll to explore</span>
    </a>
  </div>
</section>

<div class="marquee" aria-hidden="true">
  <div class="marquee__track">
    <?php for ($i = 0; $i < 2; $i++): ?>
      <div class="marquee__group">
        <?php foreach (Content::marquee() as $word): ?>
          <span><?= e($word) ?></span><i><?= icon('spark', 'ic ic-xs') ?></i>
        <?php endforeach; ?>
      </div>
    <?php endfor; ?>
  </div>
</div>
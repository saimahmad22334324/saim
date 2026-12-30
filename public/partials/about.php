<?php
declare(strict_types=1);
?>
<section class="section about" id="about">
  <div class="container">
    <div class="section__head">
      <p class="eyebrow" data-reveal><span class="eyebrow__no">01</span>About us</p>
      <h2 class="section__title" data-split>A compassionate approach to care</h2>
      <p class="section__lead" data-reveal data-delay="80">
        Treatment, counseling and rehabilitation - delivered with dignity, and shaped around
        each person's circumstances.
      </p>
    </div>

    <div class="about__grid">
      <div class="about__media">
        <figure class="about__img" data-reveal data-tilt>
          <img src="<?= e(asset('img/about.jpg')) ?>" width="1600" height="944" loading="lazy"
               alt="Inside The Helping Hands rehabilitation center">
        </figure>
        <div class="about__card" data-reveal data-delay="140">
          <span class="about__card-label">Our belief</span>
          <p>Recovery is a journey. With the right support, guidance and commitment, positive change is possible.</p>
        </div>
      </div>

      <div class="about__body">
        <?php foreach (Content::aboutParagraphs() as $i => $para): ?>
          <p class="about__para" data-reveal data-delay="<?= 60 + $i * 60 ?>"><?= e($para) ?></p>
        <?php endforeach; ?>

        <h3 class="about__sub" data-reveal>Our commitment</h3>
        <ul class="check-list">
          <?php foreach (Content::commitment() as $i => $item): ?>
            <li data-reveal data-delay="<?= 40 * $i ?>"><?= icon('check', 'ic ic-sm') ?><span><?= e($item) ?></span></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</section>

<section class="stats" aria-label="Care at a glance">
  <div class="container stats__inner">
    <?php foreach (Content::stats() as $i => $stat): ?>
      <div class="stat" data-reveal data-delay="<?= $i * 80 ?>">
        <span class="stat__no" data-count="<?= e($stat['no']) ?>">0</span>
        <div class="stat__text">
          <strong><?= e($stat['title']) ?></strong>
          <span><?= e($stat['body']) ?></span>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="section mission">
  <div class="container">
    <div class="section__head section__head--center">
      <p class="eyebrow" data-reveal><span class="eyebrow__no">02</span>Mission, vision &amp; values</p>
      <h2 class="section__title" data-split>Guided by purpose, held to standards</h2>
    </div>

    <div class="mv__grid">
      <?php foreach (Content::missionVision() as $i => $item): ?>
        <article class="mv__card" data-reveal data-delay="<?= $i * 100 ?>">
          <span class="mv__icon"><?= icon($i === 0 ? 'heart' : 'spark') ?></span>
          <h3><?= e($item['title']) ?></h3>
          <p><?= e($item['body']) ?></p>
        </article>
      <?php endforeach; ?>
    </div>

    <div class="values">
      <?php foreach (Content::values() as $i => $value): ?>
        <article class="value" data-reveal data-delay="<?= ($i % 3) * 80 ?>" data-spotlight>
          <span class="value__no"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
          <h3><?= e($value['name']) ?></h3>
          <p><?= e($value['body']) ?></p>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
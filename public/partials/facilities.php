<?php
declare(strict_types=1);
?>
<section class="section facilities" id="facilities">
  <div class="container">
    <div class="section__head">
      <p class="eyebrow" data-reveal><span class="eyebrow__no">06</span>Facilities &amp; patient support</p>
      <h2 class="section__title" data-split>A comfortable, structured and supportive environment</h2>
      <p class="section__lead" data-reveal data-delay="80">
        Twelve amenities that make daily life during care calmer, safer and more dignified.
      </p>
    </div>

    <div class="facility-grid">
      <?php foreach (Content::facilities() as $i => $group): ?>
        <article class="facility-card" data-reveal data-delay="<?= $i * 90 ?>" data-spotlight>
          <div class="facility-card__top">
            <span class="facility-card__icon"><?= icon(['family', 'shield', 'spark'][$i] ?? 'spark') ?></span>
            <h3><?= e($group['title']) ?></h3>
          </div>
          <ul>
            <?php foreach ($group['items'] as $item): ?>
              <li><?= icon('check', 'ic ic-xs') ?><?= e($item) ?></li>
            <?php endforeach; ?>
          </ul>
        </article>
      <?php endforeach; ?>

      <figure class="facility-photo" data-reveal data-delay="120" data-tilt>
        <img src="<?= e(asset('img/gallery-16.jpg')) ?>" width="1600" height="720" loading="lazy"
             alt="Patient living spaces at The Helping Hands">
        <figcaption>Patient-centered care, every day</figcaption>
      </figure>
    </div>
  </div>
</section>
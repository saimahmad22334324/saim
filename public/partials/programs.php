<?php
declare(strict_types=1);
?>
<section class="section programs" id="programs">
  <div class="programs__glow" aria-hidden="true"></div>
  <div class="container">
    <div class="programs__head">
      <p class="eyebrow eyebrow--light" data-reveal><span class="eyebrow__no">04</span>Addiction treatment programs</p>
      <h2 class="section__title section__title--light" data-split>A recovery-focused approach to every circumstance</h2>
      <p class="section__lead section__lead--light" data-reveal data-delay="80">
        Addiction can affect physical health, mental wellbeing, relationships and everyday
        responsibilities. Treatment begins with an assessment and a plan suited to the individual.
      </p>
    </div>

    <div class="programs__grid">
      <div class="programs__areas">
        <span class="programs__label" data-reveal>Areas of support</span>
        <ul>
          <?php foreach (Content::treatmentAreas() as $i => $area): ?>
            <li data-reveal data-delay="<?= $i * 50 ?>">
              <span class="programs__tick"><?= icon('check', 'ic ic-xs') ?></span><?= e($area) ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>

      <div class="programs__side">
        <article class="goal-card" data-reveal data-delay="60">
          <span class="goal-card__label">Our treatment goal</span>
          <p>
            To support individuals in regaining stability and control through appropriate
            medical care, psychological support, rehabilitation and continued guidance.
          </p>
        </article>

        <article class="counsel-card" data-reveal data-delay="140">
          <h3>Counseling &amp; mental health support</h3>
          <p>
            Counseling helps people understand their emotions, address personal challenges and
            build healthier ways of responding to difficult situations.
          </p>
          <div class="counsel-chips">
            <?php foreach (Content::counselingAreas() as $area): ?>
              <span><?= e($area) ?></span>
            <?php endforeach; ?>
          </div>
        </article>
      </div>
    </div>
  </div>
</section>
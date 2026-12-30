<?php
declare(strict_types=1);
?>
<section class="section journey" id="journey">
  <div class="container">
    <div class="section__head section__head--split">
      <div>
        <p class="eyebrow" data-reveal><span class="eyebrow__no">05</span>The recovery journey</p>
        <h2 class="section__title" data-split>One step at a time, with support at every stage</h2>
      </div>
      <p class="section__lead" data-reveal data-delay="100">
        Recovery is a gradual process. These are the stages our team walks through with each
        person - adjusting to what they actually need.
      </p>
    </div>

    <div class="timeline" data-timeline>
      <span class="timeline__track" aria-hidden="true"><span class="timeline__fill" id="timelineFill"></span></span>
      <ol class="timeline__list">
        <?php foreach (Content::journey() as $i => $step): ?>
          <li class="step" data-reveal data-delay="<?= min(200, $i * 40) ?>">
            <span class="step__dot" aria-hidden="true"></span>
            <article class="step__card">
              <span class="step__no"><?= e($step['no']) ?></span>
              <h3><?= e($step['title']) ?></h3>
              <p><?= e($step['body']) ?></p>
            </article>
          </li>
        <?php endforeach; ?>
      </ol>
    </div>

    <blockquote class="journey__quote" data-reveal>
      <span class="journey__quote-icon"><?= icon('quote') ?></span>
      <p>Recovery looks different for everyone. A realistic plan and consistent support can make a meaningful difference.</p>
      <cite>One step at a time</cite>
    </blockquote>
  </div>
</section>
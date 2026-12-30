<?php
declare(strict_types=1);
?>
<section class="section services" id="services">
  <div class="container">
    <div class="section__head section__head--split">
      <div>
        <p class="eyebrow" data-reveal><span class="eyebrow__no">03</span>Our services</p>
        <h2 class="section__title" data-split>Services built around treatment, wellbeing and rehabilitation</h2>
      </div>
      <p class="section__lead" data-reveal data-delay="100">
        Five areas of support, delivered by a team that understands recovery is rarely linear.
        Every service begins with an assessment.
      </p>
    </div>

    <ol class="service-list">
      <?php foreach (Content::services() as $i => $service): ?>
        <li class="service" data-reveal data-delay="<?= $i * 60 ?>" data-spotlight>
          <span class="service__no"><?= e($service['no']) ?></span>
          <span class="service__icon"><?= icon($service['icon']) ?></span>
          <div class="service__main">
            <h3><?= e($service['title']) ?></h3>
            <p><?= e($service['body']) ?></p>
          </div>
          <span class="service__go" aria-hidden="true"><?= icon('arrow') ?></span>
        </li>
      <?php endforeach; ?>
    </ol>
  </div>
</section>

<section class="section services-note">
  <div class="container">
    <div class="note-card" data-reveal>
      <span class="note-card__icon"><?= icon('shield') ?></span>
      <div>
        <h3>Care is guided by professional assessment</h3>
        <p>
          Every person's needs are different. Specific treatments, medicines, detoxification
          services and clinical protocols are determined by our qualified medical team following
          an assessment - never by the website.
        </p>
      </div>
      <a class="btn btn--outline" href="#contact">Ask a question <?= icon('arrow') ?></a>
    </div>
  </div>
</section>
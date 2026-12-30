<?php
declare(strict_types=1);
$shots = 19;
?>
<section class="section gallery" id="gallery">
  <div class="container">
    <div class="section__head section__head--split">
      <div>
        <p class="eyebrow" data-reveal><span class="eyebrow__no">07</span>Inside the center</p>
        <h2 class="section__title" data-split>A calm place to begin again</h2>
      </div>
      <p class="section__lead" data-reveal data-delay="90">
        Rooms, shared spaces and daily life at the center. Tap any photo to view it larger.
      </p>
    </div>

    <div class="gallery__grid">
      <?php for ($i = 1; $i <= $shots; $i++):
          $thumb = asset(sprintf('img/gallery-%02d.jpg', $i));
          $full = asset(sprintf('img/gallery-%02d@2x.jpg', $i));
      ?>
        <button class="shot" type="button" data-lightbox
                data-src="<?= e($full) ?>"
                data-alt="The Helping Hands - facility photo <?= $i ?>"
                data-reveal data-delay="<?= ($i % 6) * 50 ?>"
                aria-label="Open photo <?= $i ?> of <?= $shots ?>">
          <img src="<?= e($thumb) ?>" loading="lazy" decoding="async"
               alt="The Helping Hands - facility photo <?= $i ?>">
          <span class="shot__badge" aria-hidden="true"><?= icon('spark', 'ic ic-xs') ?></span>
        </button>
      <?php endfor; ?>
    </div>
  </div>
</section>

<section class="section team" id="team">
  <div class="container">
    <div class="section__head">
      <p class="eyebrow" data-reveal><span class="eyebrow__no">08</span>Our team</p>
      <h2 class="section__title" data-split>People committed to respectful care</h2>
      <p class="section__lead" data-reveal data-delay="80">
        A supportive care experience depends on teamwork, compassion and an understanding of
        each patient's needs.
      </p>
    </div>

    <div class="team__grid">
      <?php foreach (Content::team() as $i => $member):
          $initials = '';
          foreach (preg_split('/\s+/', str_replace('Dr. ', '', $member['name'])) as $part) {
              $initials .= mb_substr($part, 0, 1);
          }
          $photo = $member['photo'] ?? '';
      ?>
        <article class="person" data-reveal data-delay="<?= $i * 70 ?>" data-tilt>
          <?php if ($photo !== ''): ?>
            <span class="person__avatar person__avatar--photo">
              <img src="<?= e(asset($photo)) ?>" loading="lazy" decoding="async"
                   alt="<?= e($member['name']) ?> — <?= e($member['role']) ?>">
            </span>
          <?php else: ?>
            <span class="person__avatar" aria-hidden="true"><?= e(mb_strtoupper($initials)) ?></span>
          <?php endif; ?>
          <h3><?= e($member['name']) ?></h3>
          <p><?= e($member['role']) ?></p>
        </article>
      <?php endforeach; ?>
    </div>

    <div class="commit">
      <div class="commit__head" data-reveal>
        <span class="eyebrow">Our professional commitment</span>
        <h3>What every patient can expect from us</h3>
      </div>
      <ul class="commit__list">
        <?php foreach (Content::professionalCommitment() as $i => $item): ?>
          <li data-reveal data-delay="<?= $i * 50 ?>"><?= icon('check', 'ic ic-sm') ?><?= e($item) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</section>

<section class="section faq" id="faq">
  <div class="container faq__inner">
    <div class="faq__head">
      <p class="eyebrow" data-reveal><span class="eyebrow__no">09</span>Questions</p>
      <h2 class="section__title" data-split>Good questions, honest answers</h2>
      <p class="section__lead" data-reveal data-delay="80">
        Still unsure about something? Ask Hope, our website assistant, or call the center
        directly.
      </p>
      <button class="btn btn--dark" type="button" data-chat-open>
        Ask a question <?= icon('chat') ?>
      </button>
    </div>

    <div class="accordion" data-accordion>
      <?php foreach (Content::faq() as $i => $item): ?>
        <div class="acc" data-reveal data-delay="<?= $i * 40 ?>">
          <h3>
            <button class="acc__btn" type="button" aria-expanded="false" aria-controls="faq-<?= $i ?>" id="faq-btn-<?= $i ?>">
              <span><?= e($item['q']) ?></span>
              <span class="acc__icon" aria-hidden="true"></span>
            </button>
          </h3>
          <div class="acc__panel" id="faq-<?= $i ?>" role="region" aria-labelledby="faq-btn-<?= $i ?>">
            <p><?= e($item['a']) ?></p>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php
declare(strict_types=1);
?>
<section class="section contact" id="contact">
  <div class="contact__glow" aria-hidden="true"></div>
  <div class="container contact__inner">
    <div class="contact__copy">
      <p class="eyebrow eyebrow--light" data-reveal><span class="eyebrow__no">11</span>Contact</p>
      <h2 class="section__title section__title--light" data-split>Your journey can begin with a conversation</h2>
      <p class="section__lead section__lead--light" data-reveal data-delay="80">
        For information about services, treatment options or consultations, reach us on the
        details below - or send a message and our team will get back to you.
      </p>

      <div class="contact__details">
        <a class="contact__item" href="<?= e(tel_href(Content::PHONES[0])) ?>" data-reveal>
          <span class="contact__icon"><?= icon('phone') ?></span>
          <span>
            <em>Call the center</em>
            <strong><?= e(Content::PHONES[0]) ?></strong>
          </span>
        </a>
        <a class="contact__item" href="<?= e(tel_href(Content::PHONES[1])) ?>" data-reveal data-delay="60">
          <span class="contact__icon"><?= icon('phone') ?></span>
          <span>
            <em>Alternate number</em>
            <strong><?= e(Content::PHONES[1]) ?></strong>
          </span>
        </a>
        <div class="contact__item" data-reveal data-delay="120">
          <span class="contact__icon"><?= icon('pin') ?></span>
          <span>
            <em>Visit us</em>
            <strong><?= e(Content::ADDRESS) ?></strong>
          </span>
        </div>
      </div>

      <div class="contact__next" data-reveal data-delay="160">
        <span class="contact__next-label">What happens next</span>
        <ol>
          <li><span>1</span>We listen to your situation and questions.</li>
          <li><span>2</span>We explain assessment and what to expect.</li>
          <li><span>3</span>You decide the next step - no pressure.</li>
        </ol>
      </div>
    </div>

    <div class="contact__form-wrap" data-reveal data-delay="120">
      <form class="form" id="contactForm" method="post" action="<?= e(url('api/contact.php')) ?>" novalidate>
        <div class="form__head">
          <h3>Send a message</h3>
          <p>Fields marked * are required.</p>
        </div>

        <input type="hidden" name="token" value="<?= e(csrf_token()) ?>">
        <div class="hp" aria-hidden="true">
          <label for="website">Website</label>
          <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="field">
          <label for="name">Your name *</label>
          <input type="text" id="name" name="name" required autocomplete="name" placeholder="e.g. Ahmed Khan">
          <small class="field__error" data-error-for="name"></small>
        </div>

        <div class="field-row">
          <div class="field">
            <label for="phone">Phone *</label>
            <input type="tel" id="phone" name="phone" required autocomplete="tel" placeholder="03xx-xxxxxxx">
            <small class="field__error" data-error-for="phone"></small>
          </div>
          <div class="field">
            <label for="email">Email <span class="muted">(optional)</span></label>
            <input type="email" id="email" name="email" autocomplete="email" placeholder="you@example.com">
            <small class="field__error" data-error-for="email"></small>
          </div>
        </div>

        <div class="field">
          <label for="interest">This is about *</label>
          <div class="select-wrap">
            <select id="interest" name="interest" required>
              <?php foreach (Content::interests() as $interest): ?>
                <option value="<?= e($interest) ?>"><?= e($interest) ?></option>
              <?php endforeach; ?>
            </select>
            <?= icon('arrow-down', 'ic ic-xs') ?>
          </div>
          <small class="field__error" data-error-for="interest"></small>
        </div>

        <div class="field">
          <label for="message">How can we help? *</label>
          <textarea id="message" name="message" rows="4" required
                    placeholder="A few words about the situation, and the best time to call."></textarea>
          <small class="field__error" data-error-for="message"></small>
        </div>

        <label class="check">
          <input type="checkbox" id="consent" name="consent" value="1" required>
          <span>I agree that the center may contact me about this enquiry. *</span>
        </label>
        <small class="field__error" data-error-for="consent"></small>

        <button class="btn btn--gold btn--wide btn--lg" type="submit" id="contactSubmit">
          <span>Send message</span><?= icon('send') ?>
        </button>

        <p class="form__status" id="formStatus" role="status" aria-live="polite"></p>
        <p class="form__fine">
          Please do not share medical records or CNIC details here. For emergencies, call
          <a href="<?= e(tel_href(Content::PHONES[0])) ?>"><?= e(Content::PHONES[0]) ?></a>.
        </p>
      </form>
    </div>
  </div>
</section>
</main>
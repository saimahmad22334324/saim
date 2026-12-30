<?php
declare(strict_types=1);

$interests = Content::interests();
?>
<section class="section booking" id="book">
  <div class="container">
    <div class="section__head section__head--split">
      <div>
        <p class="eyebrow" data-reveal><span class="eyebrow__no">10</span>Appointments</p>
        <h2 class="section__title" data-split>Book a visit in a few taps</h2>
      </div>
      <p class="section__lead" data-reveal data-delay="80">
        Pick any free time below and we will confirm it by e-mail with a calendar invite.
        For emergencies or if you would rather talk to a person, call
        <a href="<?= e(tel_href(Content::PHONES[0])) ?>"><?= e(Content::PHONES[0]) ?></a>.
      </p>
    </div>

    <div class="book" data-booking>
      <div class="book__picker">
        <div class="book__step" data-reveal>
          <span class="book__label"><b>1</b>Choose a day</span>
          <div class="book__days" id="bookDays" role="group" aria-label="Available days"></div>
        </div>

        <div class="book__step" data-reveal data-delay="80">
          <span class="book__label"><b>2</b>Choose a time</span>
          <div class="book__times" id="bookTimes" role="group" aria-label="Available times"></div>
          <p class="book__hint" id="bookHint">Loading the free times…</p>
        </div>

        <div class="book__facts" data-reveal data-delay="140">
          <span><?= icon('path') ?><?= e((string) BOOKING_SLOT) ?>-minute appointment</span>
          <span><?= icon('pin') ?><?= e(Content::ADDRESS) ?></span>
          <span><?= icon('phone') ?>Call <?= e(Content::PHONES[0]) ?></span>
        </div>
      </div>

      <form class="form form--book" id="bookForm" novalidate data-reveal data-delay="120">
        <div class="form__head">
          <h3>Your details</h3>
          <p>We only use these to confirm the appointment.</p>
        </div>

        <div class="book__chosen" id="bookChosen" hidden>
          <span><?= icon('check', 'ic ic-xs') ?></span>
          <strong id="bookChosenText"></strong>
        </div>

        <input type="hidden" name="token" value="<?= e(csrf_token()) ?>">
        <div class="hp" aria-hidden="true">
          <label for="bookWebsite">Website</label>
          <input type="text" id="bookWebsite" name="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="field">
          <label for="bookName">Full name *</label>
          <input type="text" id="bookName" name="name" required autocomplete="name" placeholder="e.g. Ahmed Khan">
          <small class="field__error" data-error-for="name"></small>
        </div>

        <div class="field-row">
          <div class="field">
            <label for="bookEmail">E-mail *</label>
            <input type="email" id="bookEmail" name="email" required autocomplete="email" placeholder="you@example.com">
            <small class="field__error" data-error-for="email"></small>
          </div>
          <div class="field">
            <label for="bookPhone">Phone *</label>
            <input type="tel" id="bookPhone" name="phone" required autocomplete="tel" placeholder="03xx-xxxxxxx">
            <small class="field__error" data-error-for="phone"></small>
          </div>
        </div>

        <div class="field">
          <label for="bookTopic">This is about</label>
          <div class="select-wrap">
            <select id="bookTopic" name="topic">
              <?php foreach ($interests as $interest): ?>
                <option value="<?= e($interest) ?>"><?= e($interest) ?></option>
              <?php endforeach; ?>
            </select>
            <?= icon('arrow-down', 'ic ic-xs') ?>
          </div>
        </div>

        <div class="field">
          <label for="bookNotes">Anything we should know? <span class="muted">(optional)</span></label>
          <textarea id="bookNotes" name="notes" rows="2" placeholder="Best time to call, who the visit is for…"></textarea>
        </div>

        <label class="check">
          <input type="checkbox" id="bookConsent" name="consent" value="1" required>
          <span>I agree that the centre may contact me about this appointment. *</span>
        </label>
        <small class="field__error" data-error-for="consent"></small>

        <button class="btn btn--gold btn--wide btn--lg" type="submit" id="bookSubmit" disabled>
          <span>Confirm appointment</span><?= icon('arrow') ?>
        </button>

        <p class="form__status" id="bookStatus" role="status" aria-live="polite"></p>
        <p class="form__fine">
          Please do not share medical records here. This form books a time for a conversation -
          it is not medical advice.
        </p>
      </form>
    </div>
  </div>
</section>
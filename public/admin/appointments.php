<?php
declare(strict_types=1);

/**
 * Front-desk appointments page: /admin/appointments.php
 * Protected by ADMIN_PASSWORD from .env. Lists bookings, re-sends confirmations,
 * cancels an appointment (freeing the slot) and exports CSV.
 */
require __DIR__ . '/../../app/bootstrap.php';

$enabled = ADMIN_PASSWORD !== '';
$loggedIn = !empty($_SESSION['admin_ok']);
$notice = '';
$error = '';

if (isset($_GET['logout'])) {
    unset($_SESSION['admin_ok']);
    header('Location: ' . url('admin/appointments.php'));
    exit;
}

$justLoggedIn = false;

if ($enabled && is_post() && isset($_POST['password']) && !$loggedIn) {
    $gate = (new RateLimit())->hit('admin:' . client_ip(), 6, 900);
    if (!$gate['allowed']) {
        $error = 'Too many attempts. Please wait 15 minutes.';
    } elseif (hash_equals(ADMIN_PASSWORD, (string) $_POST['password'])) {
        $_SESSION['admin_ok'] = true;
        $loggedIn = true;
        $justLoggedIn = true;
    } else {
        $error = 'Wrong password.';
    }
}

/* the sign-in POST is not an action, so it must not run the CSRF check below */
if ($loggedIn && is_post() && !$justLoggedIn) {
    if (!csrf_valid((string) ($_POST['token'] ?? ''))) {
        $error = 'Session expired, please try again.';
    } else {
        $ref = strtoupper(clean_text((string) ($_POST['ref'] ?? ''), 20));
        if (isset($_POST['cancel']) && $ref !== '') {
            $result = Booking::cancel($ref, clean_text((string) ($_POST['reason'] ?? ''), 200));
            $notice = $result['ok']
                ? 'Appointment ' . $ref . ' cancelled - the slot is free again.'
                : 'Could not cancel ' . $ref . ' (' . $result['error'] . ').';
        } elseif (isset($_POST['resend']) && $ref !== '') {
            $result = Booking::resend($ref);
            $notice = $result['ok']
                ? 'Confirmation re-sent to ' . $result['to'] . '.'
                : 'Re-send failed for ' . $ref . ' (' . $result['error'] . ').';
        }
    }
}

if ($loggedIn && isset($_GET['export'])) {
    @ini_set('display_errors', '0');   /* nothing must corrupt the download */
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="appointments.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['reference', 'status', 'start', 'end', 'name', 'email', 'phone', 'topic', 'notes',
        'created', 'email_sent', 'calendar'], ',', '"', '\\');
    foreach (Booking::appointments() as $row) {
        fputcsv($out, [
            $row['ref'] ?? '', $row['status'] ?? '', $row['start'] ?? '', $row['end'] ?? '',
            $row['name'] ?? '', $row['email'] ?? '', $row['phone'] ?? '', $row['topic'] ?? '',
            $row['notes'] ?? '', $row['created_at'] ?? '', !empty($row['email_sent']) ? 'yes' : 'no',
            $row['calendar'] ?? '',
        ], ',', '"', '\\');
    }
    fclose($out);
    exit;
}

$rows = $loggedIn ? Booking::appointments() : [];
$now = new DateTimeImmutable('now', Booking::timezone());
usort($rows, static fn (array $a, array $b): int => strcmp((string) ($b['start'] ?? ''), (string) ($a['start'] ?? '')));

$upcoming = $cancelled = 0;
$now = new DateTimeImmutable('now', Booking::timezone());
foreach ($rows as $row) {
    if (($row['status'] ?? 'confirmed') === 'cancelled') {
        $cancelled++;
        continue;
    }
    try {
        $start = (new DateTimeImmutable((string) ($row['start'] ?? ''), Booking::timezone()))
            ->setTimezone(Booking::timezone());
    } catch (Throwable $e) {
        continue;
    }
    if ($start >= $now) {
        $upcoming++;
    }
}
$token = csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Appointments - The Helping Hands</title>
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body>
<header class="adm-head">
  <h1>The Helping Hands &mdash; appointments</h1>
  <p>Front desk</p>
</header>
<main class="adm-main">
<?php if (!$enabled): ?>
  <div class="adm-card">
    <strong>This page is switched off.</strong>
    <p class="adm-muted">Set <code>ADMIN_PASSWORD</code> in <code>.env</code> to enable the appointments page.</p>
  </div>

<?php elseif (!$loggedIn): ?>
  <div class="adm-card adm-login">
    <h2>Staff sign in</h2>
    <p class="adm-muted">Enter the password from <code>.env</code> (ADMIN_PASSWORD).</p>
    <?php if ($error !== ''): ?><div class="adm-notice adm-bad"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="password" name="password" autofocus autocomplete="current-password" placeholder="Password">
      <button class="adm-primary adm-wide" type="submit">Sign in</button>
    </form>
  </div>

<?php else: ?>
  <?php if ($notice !== ''): ?><div class="adm-notice adm-ok"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($error !== ''): ?><div class="adm-notice adm-bad"><?= e($error) ?></div><?php endif; ?>

  <div class="adm-stats">
    <div class="adm-stat"><b><?= count($rows) ?></b><span>Total</span></div>
    <div class="adm-stat"><b><?= $upcoming ?></b><span>Upcoming</span></div>
    <div class="adm-stat"><b><?= $cancelled ?></b><span>Cancelled</span></div>
    <div class="adm-stat"><b><?= e(Booking::mode()) ?></b><span>Diary</span></div>
  </div>

  <div class="adm-toolbar">
    <a class="adm-btn" href="<?= e(url('admin/appointments.php?export=csv')) ?>">Export CSV</a>
    <a class="adm-btn" href="<?= e(url('admin/appointments.php?logout=1')) ?>">Sign out</a>
    <span class="adm-muted">Times shown in <?= e(BOOKING_TZ) ?></span>
  </div>

  <?php
    $calClient = new GoogleCalendar();
    $calHealth = $calClient->probe();
    $calEmail = '';
    if (GOOGLE_SA_JSON !== '' && is_file(GOOGLE_SA_JSON)) {
        $sa = json_decode((string) @file_get_contents(GOOGLE_SA_JSON), true);
        $calEmail = is_array($sa) ? (string) ($sa['client_email'] ?? '') : '';
    }
  ?>
  <?php if (!$calClient->isConfigured()): ?>
    <div class="adm-notice adm-warn">
      <strong>Google Calendar is not connected.</strong>
      Slots come from the clinic hours only, and confirmed appointments are <em>not</em> written
      into your Google Calendar (they are saved here and e-mailed to the patient).
      To connect it: Google Cloud &rarr; enable the Calendar API &rarr; create a service account key,
      save it as <code>storage/google-service-account.json</code>, share your calendar with the
      service account e-mail (<em>Make changes to events</em>), then run
      <code>php _build\google_wire.php --cal=YOUR_CALENDAR_ID</code>.
      Full walkthrough: <code>CALENDAR-SETUP.md</code> section A.
    </div>
  <?php elseif (!$calHealth['ok']): ?>
    <div class="adm-notice adm-warn">
      <strong>Google Calendar is configured but not usable yet.</strong>
      <?= e((string) $calHealth['detail']) ?>.<br>
      Calendar in use: <code><?= e(GOOGLE_CALENDAR_ID) ?></code>
      <?php if ($calEmail !== ''): ?>
        &middot; share it with <code><?= e($calEmail) ?></code> as <em>Make changes to events</em>
      <?php endif; ?>.<br>
      Until then, availability falls back to the clinic hours and no events are created -
      every failure is recorded in <code>storage/booking-errors.jsonl</code>.
    </div>
  <?php else: ?>
    <div class="adm-notice adm-ok">
      <strong>Google Calendar connected.</strong>
      <?= e((string) $calHealth['detail']) ?> &middot; new bookings are written into
      <code><?= e(GOOGLE_CALENDAR_ID) ?></code>.
    </div>
  <?php endif; ?>

  <div class="adm-card">
    <?php if ($rows === []): ?>
      <p class="adm-muted">No appointments yet.</p>
    <?php else: ?>
    <table class="adm-table">
      <thead>
        <tr><th>When</th><th>Patient</th><th>Contact</th><th>Topic</th><th>Mail</th><th>Status</th><th></th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $row):
          $status = (string) ($row['status'] ?? 'confirmed');
          $isCancelled = $status === 'cancelled';
          $when = (new DateTimeImmutable((string) $row['start'], Booking::timezone()))->setTimezone(Booking::timezone());
      ?>
        <tr class="<?= $isCancelled ? 'is-cancelled' : '' ?>">
          <td><strong><?= e($when->format('D j M')) ?></strong><br><span class="adm-muted"><?= e($when->format('g:i A')) ?></span></td>
          <td><?= e((string) $row['name']) ?><br><span class="adm-muted"><?= e((string) $row['ref']) ?></span></td>
          <td><?= e((string) $row['email']) ?><br><span class="adm-muted"><?= e((string) $row['phone']) ?></span></td>
          <td><?= e((string) ($row['topic'] ?? '')) ?>
            <?php if (!empty($row['notes'])): ?><br><span class="adm-muted"><?= e((string) $row['notes']) ?></span><?php endif; ?></td>
          <td><span class="adm-badge <?= !empty($row['email_sent']) ? 'adm-badge--ok' : 'adm-badge--no' ?>">
            <?= !empty($row['email_sent']) ? 'sent' : 'not sent' ?></span></td>
          <td><span class="adm-badge <?= $isCancelled ? 'adm-badge--cx' : 'adm-badge--ok' ?>"><?= e($status) ?></span></td>
          <td class="adm-actions">
            <form method="post">
              <input type="hidden" name="token" value="<?= e($token) ?>">
              <input type="hidden" name="ref" value="<?= e((string) $row['ref']) ?>">
              <button type="submit" name="resend" value="1" title="Re-send the confirmation e-mail">Resend</button>
              <?php if (!$isCancelled): ?>
                <button class="adm-danger" type="submit" name="cancel" value="1"
                        onclick="return confirm('Cancel <?= e((string) $row['ref']) ?> and free the slot?')">Cancel</button>
              <?php endif; ?>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
<?php endif; ?>
  </main>
</body>
</html>

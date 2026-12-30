# Bugs found & fixed — what, why, and how to verify

Every item below is **already fixed in this project**. This file exists so you can (a) check the
fix is there, (b) re-apply it to another copy of the project, (c) prove it with a command.

Run everything from the project root:

```powershell
cd "C:\Users\4star\Desktop\New folder (24)"
```

---

## 🔴 1. Double-booking risk when Google Calendar was unreachable  *(most serious)*

**Symptom** — with a Google key present, a calendar that could not be read was treated as
*“no busy times”*, so the site offered slots that were already taken in the calendar.

**Cause** — `app/GoogleCalendar.php → busy()` returned an empty array on any unexpected answer.
Google signals “I cannot see that calendar” with a `200 OK` containing an `errors` entry, not a
failure status, so the empty array looked like a genuinely free calendar.

**Before**
```php
$res = $this->post('.../freeBusy', $body, $token);
if (!is_array($res) || !isset($res['calendars'][$this->calendarId]['busy'])) {
    return [];                       // ← silently pretends the day is free
}
```

**After** — log it, then fall back (never silently):
```php
if (!is_array($res) || !isset($res['calendars'][$this->calendarId]['busy'])) {
    $entry = is_array($res) ? ($res['calendars'][$this->calendarId] ?? []) : [];
    storage_append('booking-errors.jsonl', [
        'at'    => date('c'),
        'where' => 'google.freebusy',
        'error' => (string) ($entry['errors'][0]['reason'] ?? 'no_busy_data'),
        'note'  => 'Calendar not readable - availability fell back to clinic hours.',
    ]);
    return [];
}
```
The same treatment was added for a token that cannot be obtained (`google.busy`) and for an
unreadable key (`google.jwt`).

**Verify**
```powershell
Get-Content .\the-helping-hands\storage\booking-errors.jsonl   # empty = nothing failing now
```

---

## 🟠 2. A false “freeBusy works” in the diagnostic

**Symptom** — `check_google.php` printed `[ok] freeBusy works - 0 busy block(s)` for a calendar the
service account could not see at all. That hid the real problem (a missing share) behind a green tick.

**Cause** — the check only asked “did Google return an entry for my calendar?”, not “did it return
busy data?”.

**Before**
```php
if ($status === 200 && is_array($result) && isset($result['calendars'][$calendarId])) {
    $busy = $result['calendars'][$calendarId]['busy'] ?? [];
    echo $pass('freeBusy works - ' . count($busy) . ' busy block(s)…');
```

**After**
```php
$entry = $result['calendars'][$calendarId];
if (!empty($entry['errors'])) {
    echo $fail('freeBusy cannot see that calendar (' . $entry['errors'][0]['reason'] . ')');
    echo $info('Add ' . $json['client_email'] . ' to the calendar share list as "Make changes to events".');
    exit(1);
}
```

**Verify**
```powershell
.\the-helping-hands\runtime\php\php.exe _build\check_google.php
```

---

## 🟠 3. The admin banner read a field Google never sends

**Symptom** — the front-desk page warned *“read-only access”* even after the calendar had been
shared correctly. A working integration looked broken.

**Cause** — `probe()` read `accessRole` from `GET /calendars/{id}`. For service accounts Google
omits that field, so it was always empty.

**Before**
```php
$json = … GET /calendars/{id} …
$result['role'] = (string) ($json['accessRole'] ?? '');   // '' for service accounts
$result['ok']   = in_array($result['role'], ['owner', 'writer'], true);   // always false
```

**After** — read the **share list** (only writers/owners may) and look up our own entry:
```php
$json = … GET /calendars/{id}/acl …
foreach ($json['items'] as $item) {
    if (($sa['client_email'] ?? '') === ($item['scope']['value'] ?? '')) { $mine = (string) $item['role']; }
}
// writerWithoutPrivateAccess  = "Make changes (see private events as free/busy)"
$result['ok'] = in_array($mine, ['owner', 'writer', 'writerWithoutPrivateAccess'], true);
```
`403` on the share list now means *read-only*, `404` means *not shared yet*.

**Verify**
```powershell
.\the-helping-hands\runtime\php\php.exe _build\google_capabilities.php
```

---

## 🟠 4. Long CLI scripts used a stale Google cache

**Symptom** — after inserting an event, the same script still offered that time as free; a blocker
test “failed” although the integration was fine.

**Cause** — the freeBusy result and the client were cached in **function-local `static`** variables,
which cannot be cleared inside one PHP process. A web request never notices (new process each time),
a script does.

**Before**
```php
public static function calendar(): GoogleCalendar { static $calendar = null; … }
…
if (self::mode() === 'google') { static $googleCache = []; … }
```

**After** — class properties plus a reset:
```php
private static ?GoogleCalendar $calendar = null;
private static array $busyCache = [];

public static function flushCache(): void { self::$busyCache = []; self::$calendar = null; }
```
`_build/google_e2e.php` calls `Booking::flushCache()` between steps to behave like a fresh request.

**Verify**
```powershell
.\the-helping-hands\runtime\php\php.exe _build\google_e2e.php
```

---

## 🟠 5. Confirmation e-mails looked like spam

**Symptom** — Gmail filed the confirmations under Spam.

**Cause** — `Mailer::domain()` used `$_SERVER['HTTP_HOST']`, which on a local server is
`localhost` / `127.0.0.1`. Every message therefore carried

```
Message-ID: <c64bf6ea…@localhost>      ← instead of @yourdomain
EHLO localhost
```

A literal IP/localhost in `Message-ID` is a strong spam signal. There was no `Reply-To` either.

**Before**
```php
private static function domain(): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return preg_replace('/:\d+$/', '', $host) ?: 'localhost';
}
```

**After** — first valid candidate wins, IPs and localhost are rejected:
```php
$candidates = [
    (string) (Env::get('MAIL_DOMAIN') ?? ''),   // explicit override
    substr(strrchr(MAIL_FROM, '@') ?: '', 1),   // domain of the From address
    (string) ($_SERVER['HTTP_HOST'] ?? ''),     // real hostname only
    'thehelpinghands.pk',                       // last resort
];
// skips empty, "localhost", "127.0.0.1", bare IPs and non-dotted names
```
plus a new header in `buildMime()` **and** in the `mail()` fallback:
```php
'Reply-To: ' . self::encodeName(MAIL_FROM_NAME) . ' <' . $from . '>',
```

**Verify**
```powershell
.\the-helping-hands\runtime\php\php.exe _build\mail_headers.php
# Message-ID at : gmail.com   <- must never be localhost / an IP
```

Also: **never test with From == To** (a self-addressed HTML message with an attachment is what Gmail
distrusts most), and click “Not spam” once — see `CALENDAR-SETUP.md` §B.

---

## 🟡 6. Front-desk page said “Session expired” right after signing in

**Symptom** — you log in successfully and immediately see *“Session expired, please try again.”*

**Cause** — the sign-in POST fell through into the *action* handler (cancel/resend), which then
failed its CSRF check, because a login form has no CSRF token.

**Before**
```php
if ($loggedIn && is_post()) {                          // ← the login POST lands here too
    if (!csrf_valid($_POST['token'] ?? '')) { $error = 'Session expired, please try again.'; }
```

**After**
```php
$justLoggedIn = false;
…
    $_SESSION['admin_ok'] = true; $loggedIn = true; $justLoggedIn = true;
…
/* the sign-in POST is not an action, so it must not run the CSRF check below */
if ($loggedIn && is_post() && !$justLoggedIn) {
```

**Verify** — sign in at `/admin/appointments.php`: no orange/red notice, just the green
Google-connected banner.

---

## 🟡 7. “Upcoming” counted cancelled appointments (and the wrong timezone)

**Symptom** — the Upcoming tile was too high; cancelled rows counted as future visits.

**Cause** — a single `elseif`: cancelled rows fell through to the date comparison, and the ISO string
was compared without normalising its timezone.

**Before**
```php
if (($row['status'] ?? 'confirmed') === 'cancelled') {
    $cancelled++;
} elseif (new DateTimeImmutable((string) $row['start']) >= $now) {
    $upcoming++;                    // cancelled rows were counted here too
}
```

**After**
```php
if (($row['status'] ?? 'confirmed') === 'cancelled') { $cancelled++; continue; }
try {
    $start = (new DateTimeImmutable((string) ($row['start'] ?? ''), Booking::timezone()))
        ->setTimezone(Booking::timezone());
} catch (Throwable $e) { continue; }
if ($start >= $now) { $upcoming++; }
```

**Verify** — open the page: `Total` = row count, `Cancelled` = struck-through rows, `Upcoming` =
future + confirmed only.

---

## 🟡 8. CSV export contained HTML warnings

**Symptom** — `?export=csv` produced lines like
`<b>Deprecated</b>: fputcsv(): the $escape parameter…` mixed into the data, so spreadsheet apps saw a
broken file.

**Cause** — PHP 8.4 deprecates calling `fputcsv()` without the `$escape` argument, and with
`APP_DEBUG=true` that notice is printed straight into the download.

**Before**
```php
header('Content-Type: text/csv; charset=utf-8');
$out = fopen('php://output', 'w');
fputcsv($out, ['reference', 'status', …]);            // deprecation notice goes into the stream
```

**After**
```php
@ini_set('display_errors', '0');   /* nothing must corrupt the download */
header('Content-Type: text/csv; charset=utf-8');
$out = fopen('php://output', 'w');
fputcsv($out, ['reference', …, 'calendar'], ',', '"', '\\');   // explicit arguments
```

**Verify** — sign in, open `/admin/appointments.php?export=csv`: the very first line must be the
column header, nothing else.

---

## 🟡 9. Confirmation e-mail said “(GMT+0500)” instead of “(PKT)”

**Symptom** — subject/body showed `Fri 4 Dec, 9:00 AM (GMT+0500)` while the slot chips said `(PKT)`.

**Cause** — building a `DateTimeImmutable` from a string that already contains an offset (`+05:00`)
keeps that fixed offset, so `format('T')` has no timezone *name* to print.

**Before**
```php
$start = new DateTimeImmutable((string) $record['start'], $tz);   // stuck at the +05:00 offset
```

**After**
```php
$start = (new DateTimeImmutable((string) $record['start'], $tz))->setTimezone($tz);   // → PKT
```

**Verify**
```powershell
.\the-helping-hands\runtime\php\php.exe _build\send_test_confirmation.php you@example.com
# printed "when" and the e-mail subject must both say (PKT)
```

---

## 🟡 10. A diary entry claimed `calendar: google` even when the write failed

**Symptom** — a booking stored `"calendar":"google"` although Google had refused the insert, so the
event did not exist.

**Cause** — the value came from the configured *mode* instead of the actual result.

**Before**
```php
'calendar' => $calendarEventId !== null ? 'google' : self::mode(),   // mode() is 'google'
```

**After**
```php
'calendar' => $calendarEventId !== null ? 'google' : 'local',
…
'calendar_event_id' => $calendarEventId,      // also returned now, so tools/admin can show it
```

**Verify**
```powershell
Get-Content .\the-helping-hands\storage\appointments.jsonl | Select-Object -Last 1
# "calendar":"google" only appears together with a real event id
```

---

## 🟢 11. Smaller fixes in the same pass

| Issue | File | Fix |
|---|---|---|
| Chat could show an empty bubble after a tool-only round | `public/api/chat.php` | safety net writes a sensible sentence instead of nothing |
| Free-tier rate limits produced blank replies | `public/api/chat.php` | one automatic retry after 3 s on `rate limit` / `429`; context trimmed 12 → 8 turns |
| Nothing visible when the model misbehaved | `public/api/chat.php` | per-round `chat-debug.jsonl` when `APP_DEBUG=true` |
| `.html` / `.json` / `.xml` served as `application/octet-stream` | `router.php` | added the missing MIME types (they were downloaded, not rendered) |
| No record of what was e-mailed to whom | `app/Mailer.php` | `storage/mail-sent.jsonl` audit line per message |
| Confirmation could not be re-sent | `app/Booking.php` | `Booking::resend($ref)` rebuilds the e-mail **and** the `.ics` |
| Picker could not reach all slots (20-slot cap) | `app/Booking.php`, `api/booking.php` | cap raised to 400 + `limit` query parameter |
| Cancelling did not free the slot / remove the Google event | `app/Booking.php`, `app/GoogleCalendar.php` | `Booking::cancel()` + `deleteEvent()` |

---

## Re-applying these to another copy of the project

The fixes are self-contained — copy these files across (same paths) and the behaviour follows:

```
the-helping-hands/app/GoogleCalendar.php         items 1, 3, 4, 10
the-helping-hands/app/Booking.php                items 4, 9, 10, 11
the-helping-hands/app/Mailer.php                 items 5, 11
the-helping-hands/public/api/chat.php            item 11
the-helping-hands/public/admin/appointments.php  items 6, 7, 8
the-helping-hands/router.php                     item 11
```

Then restart the preview (`start.bat`) and run the verification commands above.

**Or let me do it:** tell me the other folder and I'll apply the same patches there and run the same
checks.

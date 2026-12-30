<?php
declare(strict_types=1);

/**
 * Appointment availability + booking.
 *
 * Availability comes from Google Calendar when a service account is configured,
 * otherwise from the clinic's opening hours minus everything already booked here.
 * Confirmed appointments are stored in storage/appointments.jsonl and e-mailed
 * to the client (with an .ics invite) and to the centre.
 */
final class Booking
{
    private static ?GoogleCalendar $calendar = null;
    /** @var array<string,array<int,array{start:string,end:string}>> */
    private static array $busyCache = [];

    public static function isEnabled(): bool
    {
        return BOOKING_ENABLED;
    }

    /** 'google' when credentials are present, otherwise 'local'. */
    public static function mode(): string
    {
        if (BOOKING_MODE === 'local') {
            return 'local';
        }
        if (BOOKING_MODE === 'auto') {
            return self::calendar()->isConfigured() ? 'google' : 'local';
        }
        if (BOOKING_MODE === 'google' && !self::calendar()->isConfigured()) {
            return 'local';
        }
        return 'google';
    }

    public static function calendar(): GoogleCalendar
    {
        if (self::$calendar === null) {
            self::$calendar = new GoogleCalendar();
        }
        return self::$calendar;
    }

    /**
     * Clear the per-process caches (Google busy times + calendar client).
     * The web flow never needs this - every request is a new process - but a
     * long-running CLI script (diagnostics, tests) does.
     */
    public static function flushCache(): void
    {
        self::$busyCache = [];
        self::$calendar = null;
    }

    public static function timezone(): DateTimeZone
    {
        try {
            return new DateTimeZone(BOOKING_TZ);
        } catch (Throwable $e) {
            return new DateTimeZone('Asia/Karachi');
        }
    }

    /**
     * The next free slots across the coming days.
     *
     * @return array<int,array{start:string,label:string,day:string,time:string}>
     */
    public static function slots(int $days = 5, int $limit = 8): array
    {
        $limit = max(1, min(400, $limit));
        $days = max(1, min(BOOKING_HORIZON, $days));
        $tz = self::timezone();
        $today = new DateTimeImmutable('today', $tz);
        $busy = self::busyRanges($today, $today->modify('+' . ($days + 1) . ' days'));

        $out = [];
        for ($d = 0; $d < $days && count($out) < $limit; $d++) {
            $day = $today->modify('+' . $d . ' days');
            if (!self::dayAllowed($day) || !self::withinHorizon($day)) {
                continue;
            }
            foreach (self::dayGrid($day, $busy) as $slot) {
                $out[] = $slot;
                if (count($out) >= $limit) {
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * Free slots for one calendar day (Y-m-d in the clinic timezone).
     *
     * @return array<int,array{start:string,label:string,day:string,time:string}>
     */
    public static function daySlots(string $ymd): array
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, self::timezone());
        if ($day === false || !self::dayAllowed($day) || !self::withinHorizon($day)) {
            return [];
        }
        return self::dayGrid($day, self::busyRanges($day, $day->modify('+1 day')));
    }

    /** @return array{start:string,label:string,day:string,time:string}|null */
    public static function describe(string $startIso): ?array
    {
        try {
            $start = (new DateTimeImmutable($startIso, self::timezone()))->setTimezone(self::timezone());
        } catch (Throwable $e) {
            return null;
        }
        if (!self::onGrid($start) || !self::withinHorizon($start) || $start < self::earliest()) {
            return null;
        }
        $end = $start->modify('+' . BOOKING_SLOT . ' minutes');
        foreach (self::busyRanges($start->modify('-1 minute'), $end->modify('+1 minute')) as $range) {
            if ($start < $range['end'] && $end > $range['start']) {
                return null;
            }
        }
        return self::slotPayload($start, $end);
    }

    /** Human label, e.g. "Thu 4 Dec, 11:00 AM (PKT)". */
    public static function label(DateTimeImmutable $dt): string
    {
        return $dt->format('D j M, g:i A') . ' (' . $dt->format('T') . ')';
    }

    /* ------------------------------------------------------------------ */

    /**
     * Create the appointment.
     *
     * @param array{name:string,email:string,phone:string,topic?:string,notes?:string,source?:string} $who
     * @return array<string,mixed>
     */
    public static function book(string $startIso, array $who): array
    {
        if (!self::isEnabled()) {
            return ['ok' => false, 'error' => 'booking_disabled', 'message' => 'Booking is switched off.'];
        }

        $name = clean_text($who['name'] ?? '', 80);
        $email = clean_text($who['email'] ?? '', 120);
        $phone = clean_text($who['phone'] ?? '', 24);
        $topic = clean_text($who['topic'] ?? 'Consultation', 60);
        $notes = clean_text($who['notes'] ?? '', 400);

        if (mb_strlen($name) < 2) {
            return ['ok' => false, 'error' => 'name_required', 'message' => 'Please ask for the full name.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'email_invalid', 'message' => 'Please ask for a valid e-mail address.'];
        }
        if (strlen(preg_replace('/\D+/', '', $phone) ?? '') < 9) {
            return ['ok' => false, 'error' => 'phone_invalid', 'message' => 'Please ask for a reachable phone number.'];
        }

        $slot = self::describe($startIso);
        if ($slot === null) {
            return [
                'ok' => false,
                'error' => 'slot_unavailable',
                'message' => 'That time is no longer free - please offer another slot.',
                'alternatives' => self::slots(5, 4),
            ];
        }

        $tz = self::timezone();
        $start = new DateTimeImmutable($slot['start'], $tz);
        $end = $start->modify('+' . BOOKING_SLOT . ' minutes');
        $ref = self::reference();
        $calendarEventId = null;

        if (self::mode() === 'google') {
            $result = self::calendar()->insertEvent([
                'summary' => 'Appointment - ' . $name,
                'description' => "Reference: {$ref}\nName: {$name}\nPhone: {$phone}\nE-mail: {$email}\n"
                    . "Topic: {$topic}\nNotes: {$notes}\nBooked from the website chat.",
                'location' => BOOKING_LOCATION,
                'start' => ['dateTime' => $start->format('c'), 'timeZone' => BOOKING_TZ],
                'end' => ['dateTime' => $end->format('c'), 'timeZone' => BOOKING_TZ],
                'reminders' => ['useDefault' => true],
            ]);
            if ($result['ok']) {
                $calendarEventId = $result['id'];
            } else {
                storage_append('booking-errors.jsonl', [
                    'at' => date('c'),
                    'where' => 'google.insert',
                    'error' => $result['error'],
                ]);
            }
        }

        $record = [
            'ref' => $ref,
            'created_at' => (new DateTimeImmutable('now', $tz))->format('c'),
            'start' => $start->format('c'),
            'end' => $end->format('c'),
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'topic' => $topic,
            'notes' => $notes,
            'status' => 'confirmed',
            'source' => clean_text($who['source'] ?? 'chat', 20),
            'calendar' => $calendarEventId !== null ? 'google' : 'local',
            'calendar_event_id' => $calendarEventId,
        ];

        $mail = self::sendConfirmation($record, self::ics($record));
        $record['email_sent'] = $mail['ok'];
        $record['email_transport'] = $mail['transport'];
        if (!$mail['ok']) {
            $record['email_error'] = $mail['error'];
        }
        storage_append('appointments.jsonl', $record);

        return [
            'ok' => true,
            'ref' => $ref,
            'name' => $name,
            'email' => $email,
            'when' => $slot['label'],
            'when_iso' => $slot['start'],
            'end_iso' => $end->format('c'),
            'email_sent' => $mail['ok'],
            'email_transport' => $mail['transport'],
            'calendar' => $record['calendar'],
            'calendar_event_id' => $calendarEventId,
            'location' => BOOKING_LOCATION,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public static function appointments(): array
    {
        $file = BASE_PATH . '/storage/appointments.jsonl';
        if (!is_file($file)) {
            return [];
        }
        $out = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $row = json_decode($line, true);
            if (is_array($row)) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /** Find one stored appointment by its reference. */
    public static function find(string $ref): ?array
    {
        foreach (self::appointments() as $row) {
            if (($row['ref'] ?? '') === $ref) {
                return $row;
            }
        }
        return null;
    }

    /**
     * Re-send the confirmation e-mail (and the .ics) for a stored appointment.
     * Useful when mail was not configured at booking time, or the client lost it.
     *
     * @return array{ok:bool,transport:string,error:?string,to:string,when:string}
     */
    public static function resend(string $ref): array
    {
        $file = BASE_PATH . '/storage/appointments.jsonl';
        $rows = [];
        $target = null;
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $row = json_decode($line, true);
            if (!is_array($row)) {
                continue;
            }
            if (($row['ref'] ?? '') === $ref) {
                $target = $row;
            }
            $rows[] = $row;
        }
        if ($target === null) {
            return ['ok' => false, 'transport' => 'none', 'error' => 'not_found', 'to' => '', 'when' => ''];
        }

        $mail = self::sendConfirmation($target, self::ics($target));

        $when = self::label(
            (new DateTimeImmutable((string) $target['start'], self::timezone()))->setTimezone(self::timezone())
        );
        if ($mail['ok']) {
            foreach ($rows as $i => $row) {
                if (($row['ref'] ?? '') === $ref) {
                    $rows[$i]['email_sent'] = true;
                    $rows[$i]['email_transport'] = $mail['transport'];
                    $rows[$i]['email_resent_at'] = date('c');
                    unset($rows[$i]['email_error']);
                }
            }
            $encoded = array_map(
                static fn (array $row): string => (string) json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                $rows
            );
            @file_put_contents($file, implode("\n", $encoded) . "\n", LOCK_EX);
        }

        return [
            'ok' => $mail['ok'],
            'transport' => $mail['transport'],
            'error' => $mail['error'],
            'to' => (string) $target['email'],
            'when' => $when,
        ];
    }

    /* ------------------------- internals ------------------------------ */

    private static function dayAllowed(DateTimeImmutable $day): bool
    {
        $map = ['mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 7];
        $allowed = [];
        foreach (explode(',', strtolower(BOOKING_DAYS)) as $token) {
            $token = trim($token);
            if (isset($map[$token])) {
                $allowed[] = $map[$token];
            }
        }
        if ($allowed === []) {
            $allowed = [1, 2, 3, 4, 5, 6];
        }
        return in_array((int) $day->format('N'), $allowed, true);
    }

    private static function earliest(): DateTimeImmutable
    {
        return (new DateTimeImmutable('now', self::timezone()))
            ->modify('+' . BOOKING_LEAD_HOURS . ' hours');
    }

    private static function withinHorizon(DateTimeImmutable $day): bool
    {
        $limit = (new DateTimeImmutable('today', self::timezone()))
            ->modify('+' . BOOKING_HORIZON . ' days')
            ->modify('+1 day');
        return $day < $limit;
    }

    private static function minutesOfDay(string $hhmm): int
    {
        $parts = explode(':', $hhmm);
        return ((int) ($parts[0] ?? 9) * 60) + (int) ($parts[1] ?? 0);
    }

    private static function onGrid(DateTimeImmutable $dt): bool
    {
        $minutes = ((int) $dt->format('G')) * 60 + (int) $dt->format('i');
        $open = self::minutesOfDay(BOOKING_OPEN);
        $close = self::minutesOfDay(BOOKING_CLOSE);
        if ($minutes < $open || $minutes + BOOKING_SLOT > $close) {
            return false;
        }
        return ($minutes - $open) % BOOKING_SLOT === 0;
    }

    /**
     * @param array<int,array{start:DateTimeImmutable,end:DateTimeImmutable}> $busy
     * @return array<int,array{start:string,label:string,day:string,time:string}>
     */
    private static function dayGrid(DateTimeImmutable $day, array $busy): array
    {
        $tz = self::timezone();
        $open = self::minutesOfDay(BOOKING_OPEN);
        $close = self::minutesOfDay(BOOKING_CLOSE);
        $earliest = self::earliest();
        $out = [];

        for ($m = $open; $m + BOOKING_SLOT <= $close; $m += BOOKING_SLOT) {
            $start = $day->setTime(0, 0)->modify('+' . $m . ' minutes')->setTimezone($tz);
            if ($start < $earliest) {
                continue;
            }
            $end = $start->modify('+' . BOOKING_SLOT . ' minutes');
            $taken = false;
            foreach ($busy as $range) {
                if ($start < $range['end'] && $end > $range['start']) {
                    $taken = true;
                    break;
                }
            }
            if ($taken) {
                continue;
            }
            $out[] = self::slotPayload($start, $end);
        }
        return $out;
    }

    /** @return array{start:string,label:string,day:string,time:string} */
    private static function slotPayload(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        return [
            'start' => $start->format('c'),
            'end' => $end->format('c'),
            'label' => self::label($start),
            'day' => $start->format('D j M'),
            'time' => $start->format('g:i A'),
        ];
    }

    /**
     * Everything that blocks a slot: our own bookings + (optionally) Google Calendar.
     *
     * @return array<int,array{start:DateTimeImmutable,end:DateTimeImmutable}>
     */
    private static function busyRanges(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $tz = self::timezone();
        $ranges = [];

        foreach (self::appointments() as $row) {
            if (($row['status'] ?? 'confirmed') === 'cancelled') {
                continue;
            }
            try {
                $start = (new DateTimeImmutable((string) ($row['start'] ?? ''), $tz));
                $end = new DateTimeImmutable((string) ($row['end'] ?? ''), $tz);
            } catch (Throwable $e) {
                continue;
            }
            $ranges[] = ['start' => $start, 'end' => $end];
        }

        if (self::mode() === 'google') {
            $min = $from->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            $max = $to->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            $key = $min . '|' . $max;
            if (!isset(self::$busyCache[$key])) {
                self::$busyCache[$key] = self::calendar()->busy($min, $max);
            }
            foreach (self::$busyCache[$key] as $slot) {
                try {
                    $ranges[] = [
                        'start' => (new DateTimeImmutable($slot['start']))->setTimezone($tz),
                        'end' => (new DateTimeImmutable($slot['end']))->setTimezone($tz),
                    ];
                } catch (Throwable $e) {
                    continue;
                }
            }
        }

        return $ranges;
    }

    /**
     * Mark an appointment as cancelled so the slot is free again.
     * If the event lives in Google Calendar it is removed there too.
     *
     * @return array{ok:bool,error:?string}
     */
    public static function cancel(string $ref, string $reason = ''): array
    {
        $file = BASE_PATH . '/storage/appointments.jsonl';
        if (!is_file($file)) {
            return ['ok' => false, 'error' => 'not_found'];
        }

        $rows = [];
        $found = false;
        $eventId = null;
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $row = json_decode($line, true);
            if (!is_array($row)) {
                continue;
            }
            if (($row['ref'] ?? '') === $ref) {
                $found = true;
                $eventId = $row['calendar_event_id'] ?? null;
                $row['status'] = 'cancelled';
                $row['cancelled_at'] = date('c');
                if ($reason !== '') {
                    $row['cancel_reason'] = clean_text($reason, 200);
                }
            }
            $rows[] = $row;
        }
        if (!$found) {
            return ['ok' => false, 'error' => 'not_found'];
        }

        if (is_string($eventId) && $eventId !== '' && self::mode() === 'google') {
            self::calendar()->deleteEvent($eventId);
        }

        $encoded = array_map(
            static fn (array $row): string => (string) json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $rows
        );
        @file_put_contents($file, implode("\n", $encoded) . "\n", LOCK_EX);
        return ['ok' => true, 'error' => null];
    }

    private static function reference(): string    {
        return 'HH-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    }

    /** iCalendar invite for the confirmation e-mail. */
    public static function ics(array $record): string
    {
        $tz = self::timezone();
        $start = new DateTimeImmutable((string) $record['start'], $tz);
        $end = new DateTimeImmutable((string) $record['end'], $tz);
        $stamp = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Ymd\THis\Z');
        $from = MAIL_FROM !== '' ? MAIL_FROM : ('no-reply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $domain = preg_replace('/^.*@/', '', $from) ?: 'thehelpinghands.local';

        $escape = static fn (string $v): string => str_replace(
            ['\\', ';', ',', "\r\n", "\n"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n'],
            $v
        );

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//The Helping Hands//Appointments//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:REQUEST',
            'BEGIN:VEVENT',
            'UID:' . $record['ref'] . '@' . $domain,
            'DTSTAMP:' . $stamp,
            'DTSTART:' . $start->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z'),
            'DTEND:' . $end->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z'),
            'SUMMARY:' . $escape('Appointment at The Helping Hands (' . $record['ref'] . ')'),
            'DESCRIPTION:' . $escape(
                "Reference: {$record['ref']}\nName: {$record['name']}\nPhone: {$record['phone']}\n"
                . "Topic: {$record['topic']}\nPlease arrive 10 minutes early. To change this appointment call "
                . Content::PHONES[0] . '.'
            ),
            'LOCATION:' . $escape(BOOKING_LOCATION),
            'STATUS:CONFIRMED',
            'SEQUENCE:0',
            'ORGANIZER;CN=' . $escape(SITE_NAME) . ':mailto:' . $from,
            'ATTENDEE;CN=' . $escape((string) $record['name']) . ';RSVP=TRUE:mailto:' . $record['email'],
            'BEGIN:VALARM',
            'TRIGGER:-PT2H',
            'ACTION:DISPLAY',
            'DESCRIPTION:' . $escape('Appointment reminder'),
            'END:VALARM',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Confirmation to the client (with the invite) + a copy for the centre.
     *
     * @return array{ok:bool,transport:string,error:?string}
     */
    private static function sendConfirmation(array $record, string $ics): array
    {
        $tz = self::timezone();
        $start = (new DateTimeImmutable((string) $record['start'], $tz))->setTimezone($tz);
        $when = self::label($start);
        $phones = implode(' / ', Content::PHONES);

        $subject = 'Appointment confirmed - ' . $when . ' | ' . SITE_NAME;
        $text = "Assalam-o-Alaikum {$record['name']},\n\n"
            . 'Your appointment at ' . SITE_NAME . ' ' . Content::SUFFIX . " is confirmed.\n\n"
            . "Reference: {$record['ref']}\n"
            . "Date & time: {$when}\n"
            . 'Duration: ' . BOOKING_SLOT . " minutes\n"
            . 'Where: ' . BOOKING_LOCATION . "\n"
            . "Topic: {$record['topic']}\n\n"
            . "Please arrive 10 minutes early. If you need to change or cancel, call {$phones} "
            . "and quote your reference.\n\n"
            . "A calendar invite is attached.\n\n"
            . SITE_NAME . ' - ' . Content::TAGLINE;

        $attachments = [[
            'name' => 'appointment-' . strtolower((string) $record['ref']) . '.ics',
            'type' => 'text/calendar; charset=utf-8; method=REQUEST',
            'data' => $ics,
        ]];

        $client = Mailer::send(
            (string) $record['email'],
            $subject,
            $text,
            self::htmlEmail($record, $when, $phones),
            $attachments
        );

        $notify = NOTIFY_EMAIL !== '' ? NOTIFY_EMAIL : CONTACT_EMAIL;
        if ($notify !== '') {
            Mailer::send(
                $notify,
                'New appointment - ' . $when . ' (' . $record['ref'] . ')',
                self::centreText($record, $when),
                '',
                $attachments
            );
        }

        return $client;
    }

    private static function htmlEmail(array $record, string $when, string $phones): string
    {
        $safe = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $rows = [
            'Reference' => (string) $record['ref'],
            'Date & time' => $when,
            'Duration' => BOOKING_SLOT . ' minutes',
            'Where' => BOOKING_LOCATION,
            'Topic' => (string) $record['topic'],
        ];
        $cells = '';
        foreach ($rows as $label => $value) {
            $cells .= '<tr>'
                . '<td style="padding:9px 14px;border-bottom:1px solid #e4e9f3;'
                . 'font:600 12px/1.4 Segoe UI,Arial,sans-serif;color:#5a6b8f;text-transform:uppercase;'
                . 'letter-spacing:.08em;white-space:nowrap">' . $safe($label) . '</td>'
                . '<td style="padding:9px 14px;border-bottom:1px solid #e4e9f3;'
                . 'font:400 14.5px/1.5 Segoe UI,Arial,sans-serif;color:#14224e">' . $safe($value) . '</td>'
                . '</tr>';
        }

        return '<!doctype html><html><body style="margin:0;background:#f2f5fb;padding:24px 12px">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;'
            . 'margin:auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e4e9f3">'
            . '<tr><td style="background:#0b1c7c;padding:22px 24px">'
            . '<div style="font:800 19px/1.2 Georgia,serif;color:#ffffff;letter-spacing:.2px">'
            . $safe(SITE_NAME) . '</div>'
            . '<div style="font:600 10.5px/1.6 Segoe UI,Arial,sans-serif;color:#8ad84d;letter-spacing:.22em;'
            . 'text-transform:uppercase;margin-top:6px">' . $safe(Content::TAGLINE) . '</div>'
            . '</td></tr>'
            . '<tr><td style="padding:26px 24px 8px">'
            . '<p style="margin:0 0 14px;font:400 15px/1.6 Segoe UI,Arial,sans-serif;color:#243352">'
            . 'Assalam-o-Alaikum ' . $safe((string) $record['name']) . ',</p>'
            . '<p style="margin:0 0 18px;font:400 15px/1.6 Segoe UI,Arial,sans-serif;color:#243352">'
            . 'Your appointment is <strong style="color:#0b1c7c">confirmed</strong>. '
            . 'Here are the details:</p>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" '
            . 'style="border-collapse:collapse;border:1px solid #e4e9f3;border-radius:10px;overflow:hidden">'
            . $cells . '</table>'
            . '<p style="margin:18px 0 0;font:400 14px/1.6 Segoe UI,Arial,sans-serif;color:#3b4a68">'
            . 'Please arrive 10 minutes early. To change or cancel, call ' . $safe($phones)
            . ' and quote your reference.</p>'
            . '<p style="margin:14px 0 0;font:400 13px/1.6 Segoe UI,Arial,sans-serif;color:#5a6b8f">'
            . 'The calendar invite is attached. This message is a general confirmation, not medical advice.</p>'
            . '</td></tr>'
            . '<tr><td style="padding:18px 24px 24px">'
            . '<a href="' . $safe(tel_href(Content::PHONES[0])) . '" style="display:inline-block;'
            . 'padding:11px 18px;border-radius:999px;background:#4cb914;color:#0b1c7c;'
            . 'font:700 13.5px/1 Segoe UI,Arial,sans-serif;text-decoration:none">Call the centre</a>'
            . '</td></tr></table>'
            . '<p style="max-width:560px;margin:14px auto 0;font:400 11.5px/1.5 Segoe UI,Arial,sans-serif;'
            . 'color:#7b88a3;text-align:center">' . $safe(SITE_NAME) . ' ' . $safe(Content::SUFFIX)
            . ' - ' . $safe(BOOKING_LOCATION) . '</p>'
            . '</body></html>';
    }

    private static function centreText(array $record, string $when): string
    {
        return "New appointment from the website chat\n\n"
            . "Reference: {$record['ref']}\n"
            . "When: {$when}\n"
            . "Name: {$record['name']}\n"
            . "Phone: {$record['phone']}\n"
            . "E-mail: {$record['email']}\n"
            . "Topic: {$record['topic']}\n"
            . "Notes: {$record['notes']}\n"
            . "Calendar: {$record['calendar']}\n";
    }
}
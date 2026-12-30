<?php
declare(strict_types=1);

/**
 * LocalBrain - the assistant that needs no API at all.
 *
 * Answers from the clinic's own content (Content::* + .env) using keyword intents, and
 * runs the same appointment flow: offer real free slots -> collect name/e-mail/phone
 * -> book -> confirm. Used when there is no GROQ_API_KEY, CHAT_MODE=local, the network
 * is down, or the AI call fails / is rate-limited.
 */
final class LocalBrain
{
    /**
     * @param array<int,array{role:string,content:string}> $history
     * @return array{text:string,slots:?array<int,array<string,string>>,booked:?array<string,mixed>}
     */
    public static function respond(array $history): array
    {
        $users = [];
        $bots = [];
        foreach ($history as $msg) {
            $role = (string) ($msg['role'] ?? 'user');
            $text = trim((string) ($msg['content'] ?? ''));
            if ($text === '') {
                continue;
            }
            if ($role === 'user') {
                $users[] = $text;
            } else {
                $bots[] = $text;
            }
        }
        if ($users === []) {
            return ['text' => Knowledge::welcome(), 'slots' => null, 'booked' => null];
        }

        $last = strtolower((string) (end($users) ?: ''));
        $flat = strtolower(implode(' ', $users));
        $urdu = self::looksUrdu($flat);

        if (Booking::isEnabled() && self::isBookingTalk($flat)) {
            return self::bookingFlow($users, $bots, $last);
        }

        $best = null;
        $bestScore = 0;
        foreach (self::intents() as $name => $keys) {
            $score = 0;
            foreach ($keys as $key) {
                /* leading word boundary: "service" matches "services", but "salam" does not
                   match inside "assalam" and "ice" does not match inside "police" */
                $pattern = '/\b' . preg_quote($key, '/') . '/i';
                if (preg_match($pattern, $flat) === 1) {
                    $score += 2;
                }
                if (preg_match($pattern, $last) === 1) {
                    $score += 3;
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $name;
            }
        }

        if ($best === null) {
            return ['text' => self::fallback(), 'slots' => null, 'booked' => null];
        }

        $text = self::answer($best, $urdu);
        if ($best === 'hours' && Booking::isEnabled()) {
            $slots = Booking::slots(5, 3);
            if ($slots !== []) {
                $text .= "\n\nThe next free times are " . self::joinSlots($slots) . '.';
            }
        }
        return ['text' => $text, 'slots' => null, 'booked' => null];
    }

    /**
     * @param array<int,string> $users
     * @param array<int,string> $bots
     * @return array{text:string,slots:?array<int,array<string,string>>,booked:?array<string,mixed>}
     */
    private static function bookingFlow(array $users, array $bots, string $last): array
    {
        $flat = strtolower(implode("\n", $users));
        $botFlat = strtolower(implode("\n", $bots));

        $topic = 'Consultation';
        $topicGiven = false;
        foreach ([
            'assessment' => 'Assessment',
            'counsel' => 'Counseling',
            'psychiatric' => 'Psychiatric assessment',
            'family' => 'Family support',
            'admission' => 'Facilities & admissions',
        ] as $key => $label) {
            if (str_contains($flat, $key)) {
                $topic = $label;
                $topicGiven = true;
                break;
            }
        }

        $details = self::extractDetails($users);
        $missing = [];
        foreach (['name', 'email', 'phone'] as $field) {
            if ($details[$field] === '') {
                $missing[] = $field;
            }
        }

        $askFor = static function (array $fields): string {
            $words = [
                'name' => 'your full name',
                'email' => 'an e-mail address (the confirmation goes there)',
                'phone' => 'a phone number we can reach you on',
            ];
            return self::joinList(array_map(static fn (string $f): string => $words[$f], $fields));
        };

        /* 1. no slot chosen yet -> show the real free times and collect details alongside */
        $chosen = self::matchSlot($flat, $botFlat);
        if ($chosen === null) {
            $slots = Booking::slots(5, 6);
            if ($slots === []) {
                return [
                    'text' => 'There are no online times left right now. Please call ' . Content::PHONES[0]
                        . ' and we will find a slot for you.',
                    'slots' => null,
                    'booked' => null,
                ];
            }
            $asked = str_contains($botFlat, 'free time') || str_contains($botFlat, 'which one suits');
            $text = $asked
                ? 'Here are the free times again - which one suits you?'
                : 'Happy to help you book an appointment. Here are the free times:';
            if ($missing !== []) {
                $text .= "\n\nWhile you choose, please tell me " . $askFor($missing) . '.';
            }
            return ['text' => $text, 'slots' => array_slice($slots, 0, 6), 'booked' => null];
        }

        /* 2. a slot is picked but details are missing */
        if ($missing !== []) {
            return [
                'text' => 'Noted - ' . $chosen['label'] . '. I just need ' . $askFor($missing) . '.',
                'slots' => null,
                'booked' => null,
            ];
        }

        /* 3. everything present: confirm, then book */
        return self::finishBooking($chosen, $details, $topic, $topicGiven, $last);
    }

    /**
     * @param array{start:string,label:string,day:string,time:string} $chosen
     * @param array{name:string,email:string,phone:string} $details
     * @return array{text:string,slots:?array<int,array<string,string>>,booked:?array<string,mixed>}
     */
    private static function finishBooking(
        array $chosen,
        array $details,
        string $topic,
        bool $topicGiven,
        string $last
    ): array {
        if (!self::isConfirmation($last)) {
            return [
                'text' => 'Just to confirm: ' . $chosen['label'] . ' for ' . $details['name'] . ' ('
                    . $details['email'] . ', ' . $details['phone'] . ')'
                    . ($topicGiven ? ', about ' . $topic : '')
                    . '. Reply "yes" and I will book it.',
                'slots' => null,
                'booked' => null,
            ];
        }

        $result = Booking::book($chosen['start'], [
            'name' => $details['name'],
            'email' => $details['email'],
            'phone' => $details['phone'],
            'topic' => $topic,
            'notes' => 'Booked in the website chat (offline assistant).',
            'source' => 'chat-local',
        ]);

        if (!$result['ok']) {
            $alt = $result['alternatives'] ?? Booking::slots(5, 4);
            return [
                'text' => 'That time was just taken - sorry about that.'
                    . ($alt !== [] ? ' Free instead: ' . self::joinSlots(array_slice($alt, 0, 4)) . '.' : '')
                    . ' Please pick another.',
                'slots' => $alt !== [] ? array_slice($alt, 0, 6) : null,
                'booked' => null,
            ];
        }

        return [
            'text' => 'Done - your appointment is confirmed for ' . $result['when'] . ' (reference '
                . $result['ref'] . '). '
                . ($result['email_sent']
                    ? 'A confirmation e-mail with a calendar invite is on its way to ' . $result['email']
                      . ' - please check the spam folder too.'
                    : 'Our team will confirm by phone on ' . implode(' / ', Content::PHONES) . '.')
                . ' Please arrive 10 minutes early.',
            'slots' => null,
            'booked' => [
                'reference' => $result['ref'],
                'when' => $result['when'],
                'email' => $result['email'],
                'email_sent' => (bool) $result['email_sent'],
                'calendar' => $result['calendar'],
            ],
        ];
    }

    /* ==================== content answers ==================== */

    /** @return array<string,array<int,string>> intent => trigger keywords */
    private static function intents(): array
    {
        return [
            'greeting' => ['hello', 'hi', 'salam', 'assalam', 'greetings', 'good morning', 'good evening', 'hey'],
            'services' => ['service', 'what do you offer', 'what do you do', 'treatment', 'help with'],
            'programs' => ['heroin', 'opioid', 'alcohol', 'cannabis', 'charas', 'ganja', 'cocaine', 'ice', 'meth',
                'addiction', 'drug', 'weed', 'sharab', 'prescription', 'de-addiction', 'detox', 'nasha'],
            'counseling' => ['counsel', 'therapy', 'therapist', 'psycholog', 'mental'],
            'journey' => ['journey', 'process', 'steps', 'stages', 'how does it work', 'what happens'],
            'facilities' => ['facilit', 'room', 'ward', 'vip', 'meal', 'food', 'accommodation', 'stay', 'amenit',
                'air condition', 'exercise', 'prayer'],
            'team' => ['team', 'doctor', 'staff', 'who works', 'director', 'psychiatrist'],
            'contact' => ['contact', 'phone', 'number', 'call', 'reach', 'email', 'address', 'where are you',
                'location', 'map', 'kahan'],
            'hours' => ['hours', 'timing', 'open', 'close', 'when are you open', 'opening'],
            'family' => ['family', 'parents', 'mother', 'father', 'wife', 'husband', 'brother', 'sister', 'son',
                'daughter', 'relative'],
            'confidential' => ['confidential', 'private', 'privacy', 'secret', 'tell anyone', 'record'],
            'emergency' => ['emergency', 'urgent', 'overdose', 'suicide', 'danger', 'immediately'],
            'fees' => ['fee', 'price', 'cost', 'charge', 'how much', 'expensive', 'afford', 'kitna', 'rate',
                'payment', 'insurance'],
            'medical' => ['dose', 'dosage', 'medicine', 'tablet', 'withdrawal', 'symptom', 'diagnos',
                'how long will it take'],
            'values' => ['values', 'mission', 'vision', 'philosophy'],
            'thanks' => ['thank', 'shukriya'],
            'bye' => ['bye', 'goodbye', 'khuda hafiz', 'see you'],
        ];
    }

    private static function answer(string $intent, bool $urdu): string
    {
        $phones = implode(' / ', Content::PHONES);
        $services = implode(', ', array_map(static fn (array $s): string => $s['title'], Content::services()));
        $journey = implode(' -> ', array_map(static fn (array $s): string => $s['title'], Content::journey()));
        $facilities = implode('; ', array_map(
            static fn (array $g): string => $g['title'] . ' - ' . implode(', ', $g['items']),
            Content::facilities()
        ));
        $team = implode(', ', array_map(
            static fn (array $t): string => $t['name'] . ' (' . $t['role'] . ')',
            Content::team()
        ));
        $values = implode(', ', array_map(static fn (array $v): string => $v['name'], Content::values()));

        switch ($intent) {
            case 'greeting':
                return $urdu
                    ? 'Assalam-o-Alaikum. ' . Content::NAME . ' Rehabilitation Center mein khush aamdeed. '
                      . 'Aap services, treatment, facilities ya appointment ke baare mein pooch sakte hain.'
                    : 'Assalam-o-Alaikum, and welcome to ' . Content::NAME . ' Rehabilitation Center. '
                      . 'I can explain our services, treatment programmes, facilities, or book an appointment for you.';
            case 'services':
                return 'We provide five core services: ' . $services
                    . '. Everything starts with an assessment so the plan fits the person.';
            case 'programs':
                return 'We support addiction treatment for: ' . implode(', ', Content::treatmentAreas())
                    . '. Treatment begins with an assessment; the medical team decides detox and medicines.';
            case 'counseling':
                return 'Our counseling areas are: ' . implode(', ', Content::counselingAreas())
                    . '. The right format is decided after a professional assessment.';
            case 'journey':
                return 'The recovery journey has six stages: ' . $journey . '.';
            case 'facilities':
                return 'The centre offers: ' . $facilities . '.';
            case 'team':
                return 'Our team: ' . $team . '.';
            case 'contact':
                if ($urdu) {
                    return 'Aap hum se ' . str_replace(' / ', ' ya ', $phones) . ' par rabta kar sakte hain. '
                        . 'Hamara pata: ' . Content::ADDRESS . '. Phone karna sab se jaldi hota hai.';
                }
                return 'You can reach us on ' . $phones . '. We are at ' . Content::ADDRESS
                    . '. Calling is the fastest way - you do not need an appointment to ask a question.';
            case 'hours':
                if ($urdu) {
                    return 'Hum ' . BOOKING_DAYS . ', ' . BOOKING_OPEN . ' se ' . BOOKING_CLOSE . ' (' . BOOKING_TZ
                        . ') tak khule hain. Har appointment ' . BOOKING_SLOT . ' minute ki hoti hai.';
                }
                return 'We are open ' . BOOKING_DAYS . ', ' . BOOKING_OPEN . ' to ' . BOOKING_CLOSE
                    . ' (' . BOOKING_TZ . '). Appointments are ' . BOOKING_SLOT . ' minutes.';
            case 'family':
                return 'Yes - family support is part of our approach. We help relatives understand addiction and '
                    . 'support their loved one, where appropriate and with the patient\'s consent.';
            case 'confidential':
                return 'Confidentiality is one of our core values - personal information is handled with care and '
                    . 'respect. I would not ask for records or CNIC details here; for anything sensitive please call '
                    . $phones . '.';
            case 'emergency':
                return 'If this is an emergency, please call ' . $phones . ' right now, or go to the nearest hospital '
                    . 'emergency department. We can arrange admission once you are safe.';
            case 'fees':
                return 'We do not publish fees here, because the plan depends on the assessment and length of stay. '
                    . 'Please call ' . $phones . ' - the team will explain everything, including payment options.';
            case 'medical':
                return 'I cannot give medical advice, doses or detox instructions - those decisions belong to our '
                    . 'qualified medical team after an assessment. Please call ' . $phones . ' and they will guide you.';
            case 'values':
                return 'Our values: ' . $values . '. ' . Content::missionVision()[1]['body'];
            case 'thanks':
                return 'You are most welcome. If anything else comes up, call ' . $phones . '.';
            case 'bye':
                return 'Take care. We are here on ' . $phones . ' whenever you need us.';
            default:
                return self::fallback();
        }
    }

    /* ==================== parsing helpers ==================== */

    private static function looksUrdu(string $text): bool
    {
        if (preg_match('/[\x{0600}-\x{06FF}]/u', $text) === 1) {
            return true;   // actual Urdu script
        }
        $markers = ['kahan', 'kitna', 'kitne', 'chahiye', 'madad', 'nahi', 'haan', 'bhai', 'behen', 'ilaj',
            'dawai', 'paisa', 'kya', 'aap', 'mera', 'nasha', 'milna', 'waqt', 'acha', 'sharab'];
        $hits = 0;
        foreach ($markers as $marker) {
            if (preg_match('/\b' . preg_quote($marker, '/') . '/i', $text) === 1) {
                $hits++;
            }
        }
        if ($hits >= 2) {
            return true;
        }
        if ($hits === 1) {
            /* a lone "salam" in an otherwise English sentence is not Pakistani Urdu */
            return preg_match('/\b(the|what|how|where|when|who|which|can|could|would|you|your|please|services|'
                . 'offer|price|appointment|help|need|want|book|hours|cost|charge)\b/i', $text) !== 1;
        }
        return false;
    }

    private static function isBookingTalk(string $text): bool
    {
        /* "what are your visiting hours?" is a question, not a booking request */
        if (preg_match('/\b(hours|timing|timings|opening|open|close|closing|address|location|price|fee|fees|cost|charge)\b/i', $text) === 1) {
            return false;
        }
        foreach (['book', 'appointment', 'appoint', 'schedule', 'reserve', 'slot', 'visit', 'come in',
                     'milna', 'waqt', 'aana', 'admission'] as $key) {
            if (preg_match('/\b' . preg_quote($key, '/') . '/i', $text) === 1) {
                return true;
            }
        }
        return false;
    }

    private static function isConfirmation(string $text): bool
    {
        return (bool) preg_match(
            '/\b(yes|yeah|yep|yup|sure|ok|okay|confirm|confirmed|go ahead|book it|do it|please do|'
            . 'haan|ji haan|theek|thik|bilkul|sahi)\b/i',
            $text
        );
    }

    /**
     * @param array<int,string> $users
     * @return array{name:string,email:string,phone:string}
     */
    private static function extractDetails(array $users): array
    {
        $name = '';
        $email = '';
        $phone = '';

        foreach ($users as $raw) {
            if ($email === '' && preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $raw, $m) === 1) {
                $email = strtolower($m[0]);
            }
            if ($phone === '' && preg_match('/(\+?\d[\d\s\-()]{7,}\d)/', $raw, $m) === 1) {
                $digits = (string) preg_replace('/\D/', '', $m[0]);
                if (strlen($digits) >= 9 && strlen($digits) <= 15) {
                    $phone = trim($m[0]);
                }
            }
            if ($name === '' && preg_match('/(?:my name is|name is|i am|i\'m|this is|mera naam)\s+([a-z][a-z\s\'.\-]{1,40})/i', $raw, $m) === 1) {
                $candidate = trim((string) preg_replace('/[^a-z\s\'.\-]/i', '', $m[1]));
                if (mb_strlen(trim($candidate)) >= 2) {
                    $name = ucwords(strtolower(trim($candidate)));
                }
            }
        }

        /* derive a name from an alphabetic e-mail local part (ahmed.khan@… -> Ahmed Khan) */
        if ($name === '' && $email !== '') {
            $local = strstr($email, '@', true) ?: '';
            if (preg_match('/^[a-z]+([._-][a-z]+){0,2}$/', $local) === 1) {
                $name = ucwords(str_replace(['.', '_', '-'], ' ', $local));
            }
        }

        return ['name' => (string) $name, 'email' => $email, 'phone' => $phone];
    }

    /** @return array{start:string,label:string,day:string,time:string}|null */
    private static function matchSlot(string $flat, string $botFlat): ?array
    {
        $slots = Booking::slots(5, 40);
        if ($slots === []) {
            return null;
        }

        /* 1. the widget's slot chip sends "… start 2026-12-07T09:00:00+05:00" */
        if (preg_match('/\d{4}-\d{2}-\d{2}[t ]\d{1,2}:\d{2}/i', $flat, $m) === 1) {
            $needle = strtolower(str_replace(' ', 't', $m[0]));
            foreach ($slots as $slot) {
                if (str_starts_with(strtolower($slot['start']), substr($needle, 0, 16))) {
                    return $slot;
                }
            }
        }

        /* 2. a clock time the visitor typed ("10:00", "10 am", "1030") */
        foreach ($slots as $slot) {
            $time = strtolower($slot['time']);                      // "10:00 am"
            $compact = preg_replace('/\D/', '', $slot['time']);     // "1000"
            $variants = [$time, str_replace(' ', '', $time), substr($time, 0, -3),      // "10:00 am","10:00am","10:00"
                ltrim(substr($time, 0, 4), '0') . ':' . substr($time, 2, 2)];           // "10:00"
            foreach ($variants as $variant) {
                if ($variant !== '' && strlen($variant) >= 4 && str_contains($flat, $variant)) {
                    return $slot;
                }
            }
            if ($compact !== '' && preg_match('/(?<!\d)' . $compact . '(?!\d)/', (string) preg_replace('/\D/', ' ', $flat)) === 1) {
                return $slot;
            }
        }

        /* 3. only a weekday ("friday") -> first slot that day */
        $days = ['monday' => 'Mon', 'tuesday' => 'Tue', 'wednesday' => 'Wed', 'thursday' => 'Thu',
            'friday' => 'Fri', 'saturday' => 'Sat', 'sunday' => 'Sun'];
        foreach ($days as $word => $short) {
            if (str_contains($flat, $word) || str_contains($flat, strtolower($short) . ' ')) {
                foreach ($slots as $slot) {
                    if (str_starts_with($slot['day'], $short)) {
                        return $slot;
                    }
                }
            }
        }

        /* 4. "first available" style answers */
        if (preg_match('/\b(first|earliest|any|anytime|whatever|sooner|jaldi)\b/i', $flat) === 1) {
            return $slots[0];
        }

        return null;
    }

    /** @param array<int,string> $items */
    private static function joinList(array $items): string
    {
        $items = array_values(array_filter($items, static fn (string $i): bool => $i !== ''));
        if (count($items) <= 1) {
            return (string) ($items[0] ?? '');
        }
        $last = array_pop($items);
        return implode(', ', $items) . ' and ' . $last;
    }

    /** @param array<int,array{label:string}> $slots */
    private static function joinSlots(array $slots): string
    {
        return self::joinList(array_map(static fn (array $s): string => (string) $s['label'], $slots));
    }

    private static function fallback(): string
    {
        $phones = implode(' / ', Content::PHONES);
        return 'I can help with: our services, treatment programmes, counseling, the recovery journey, facilities, '
            . "visiting hours, family support, or booking an appointment.\n\n"
            . 'Ask me any of those, or call ' . $phones . ' and a member of the team will speak with you.';
    }
}
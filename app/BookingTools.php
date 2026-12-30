<?php
declare(strict_types=1);

/**
 * The chatbot's appointment tools (OpenAI-style function definitions + runner).
 * The model can only see free slots that the diary really reports, and it can
 * only create an appointment through the same validated path the site uses.
 */
final class BookingTools
{
    /** @return array<int,array<string,mixed>> */
    public static function definitions(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'check_availability',
                    'description' => 'Read the clinic diary (Google Calendar when connected) and return the next free '
                        . 'appointment slots. Use this whenever the visitor wants to book, asks about availability or '
                        . 'opening hours, or asks when they could come in.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'days' => [
                                'type' => 'integer',
                                'description' => 'How many days ahead to search (1-14). Default 5.',
                            ],
                            'date' => [
                                'type' => 'string',
                                'description' => 'Optional single day to list, formatted YYYY-MM-DD.',
                            ],
                        ],
                        'required' => [],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'book_appointment',
                    'description' => 'Reserve one slot returned by check_availability and e-mail the confirmation to the '
                        . 'visitor. Only call this after the visitor has agreed to a specific slot AND given their full '
                        . 'name, e-mail address and phone number.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'start' => [
                                'type' => 'string',
                                'description' => 'Exact start of the chosen slot, copied from check_availability '
                                    . '(ISO 8601, e.g. 2026-12-04T11:00:00+05:00).',
                            ],
                            'name' => ['type' => 'string', 'description' => 'Visitor full name.'],
                            'email' => ['type' => 'string', 'description' => 'Visitor e-mail for the confirmation.'],
                            'phone' => ['type' => 'string', 'description' => 'Visitor phone number.'],
                            'topic' => ['type' => 'string', 'description' => 'What the appointment is about.'],
                            'notes' => ['type' => 'string', 'description' => 'Anything else the team should know.'],
                        ],
                        'required' => ['start', 'name', 'email', 'phone'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    public static function run(string $name, array $args): array
    {
        if (!Booking::isEnabled()) {
            return [
                'ok' => false,
                'error' => 'booking_disabled',
                'message' => 'Online booking is off. Offer the phone number instead.',
            ];
        }

        return match ($name) {
            'check_availability' => self::availability($args),
            'book_appointment' => self::book($args),
            default => ['ok' => false, 'error' => 'unknown_tool'],
        };
    }

    /** @param array<string,mixed> $args */
    private static function availability(array $args): array
    {
        $date = isset($args['date']) ? trim((string) $args['date']) : '';
        $days = isset($args['days']) ? (int) $args['days'] : 5;

        $slots = $date !== ''
            ? Booking::daySlots(substr($date, 0, 10))
            : Booking::slots($days, 8);

        $simple = array_map(static fn (array $s): array => [
            'start' => $s['start'],
            'label' => $s['label'],
        ], $slots);

        return [
            'ok' => true,
            'timezone' => BOOKING_TZ,
            'source' => Booking::mode() === 'google' ? 'google_calendar' : 'clinic_hours',
            'slot_minutes' => BOOKING_SLOT,
            'location' => BOOKING_LOCATION,
            'slots' => $simple,
            'note' => $simple === []
                ? 'No free slots in that window. Offer the phone numbers for an urgent case.'
                : 'Offer at most 3 of these times in a natural sentence, then ask which one suits. '
                    . 'Copy the ISO "start" exactly when booking.',
        ];
    }

    /** @param array<string,mixed> $args */
    private static function book(array $args): array
    {
        $result = Booking::book((string) ($args['start'] ?? ''), [
            'name' => (string) ($args['name'] ?? ''),
            'email' => (string) ($args['email'] ?? ''),
            'phone' => (string) ($args['phone'] ?? ''),
            'topic' => (string) ($args['topic'] ?? 'Consultation'),
            'notes' => (string) ($args['notes'] ?? ''),
            'source' => 'chat',
        ]);

        if (!$result['ok']) {
            return $result;
        }

        return [
            'ok' => true,
            'reference' => $result['ref'],
            'when' => $result['when'],
            'when_iso' => $result['when_iso'],
            'email' => $result['email'],
            'email_sent' => $result['email_sent'],
            'calendar' => $result['calendar'],
            'location' => $result['location'],
            'note' => $result['email_sent']
                ? 'Confirmation e-mail sent with a calendar invite. Tell the visitor to check their inbox and spam.'
                : 'The appointment is in the diary but the confirmation e-mail could not be sent - tell the '
                    . 'visitor the team will confirm by phone and give the phone numbers.',
        ];
    }
}
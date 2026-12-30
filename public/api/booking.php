<?php
declare(strict_types=1);

/**
 * Appointment API for the widget.
 *   GET  /api/booking.php?action=slots[&days=5]   -> free slots
 *   GET  /api/booking.php?action=day&date=Y-m-d  -> free slots for one day
 *   POST /api/booking.php                        -> book {start,name,email,phone,topic,notes,token}
 */
require __DIR__ . '/../../app/bootstrap.php';

header('X-Content-Type-Options: nosniff');

if (!Booking::isEnabled()) {
    json_response(['ok' => false, 'message' => 'Online booking is currently closed.'], 503);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $gate = (new RateLimit())->hit('slots:' . client_ip(), 60, 300);
    if (!$gate['allowed']) {
        json_response(['ok' => false, 'message' => 'Too many requests, please slow down.'], 429);
    }
    $action = (string) ($_GET['action'] ?? 'slots');
    if ($action === 'day') {
        $date = substr((string) ($_GET['date'] ?? ''), 0, 10);
        $slots = Booking::daySlots($date);
    } else {
        $days = (int) ($_GET['days'] ?? 5);
        $limit = (int) ($_GET['limit'] ?? 10);
        $slots = Booking::slots($days, $limit);
    }
    json_response([
        'ok' => true,
        'timezone' => BOOKING_TZ,
        'source' => Booking::mode(),
        'slot_minutes' => BOOKING_SLOT,
        'location' => BOOKING_LOCATION,
        'slots' => $slots,
    ]);
}

if ($method !== 'POST') {
    json_response(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

$raw = file_get_contents('php://input') ?: '';
$raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

if (clean_text((string) ($data['website'] ?? ''), 200) !== '') {
    json_response(['ok' => true, 'message' => 'Thank you.']);
}
if (!csrf_valid((string) ($data['token'] ?? ''))) {
    json_response(['ok' => false, 'message' => 'Your session expired. Please reload the page.'], 419);
}

$gate = (new RateLimit())->hit('book:' . client_ip(), 8, 3600);
if (!$gate['allowed']) {
    json_response([
        'ok' => false,
        'message' => 'Several appointments were requested from this connection. Please call '
            . Content::PHONES[0] . ' instead.',
    ], 429);
}

$result = Booking::book((string) ($data['start'] ?? ''), [
    'name' => (string) ($data['name'] ?? ''),
    'email' => (string) ($data['email'] ?? ''),
    'phone' => (string) ($data['phone'] ?? ''),
    'topic' => (string) ($data['topic'] ?? 'Consultation'),
    'notes' => (string) ($data['notes'] ?? ''),
    'source' => 'form',
]);

if (!$result['ok']) {
    json_response([
        'ok' => false,
        'message' => (string) ($result['message'] ?? 'That slot is not available.'),
        'error' => (string) ($result['error'] ?? 'error'),
        'alternatives' => $result['alternatives'] ?? [],
    ], $result['error'] === 'slot_unavailable' ? 409 : 422);
}

json_response([
    'ok' => true,
    'message' => 'Appointment confirmed for ' . $result['when'] . '. Reference ' . $result['ref']
        . ($result['email_sent'] ? ' - a confirmation e-mail is on its way.' : '. The team will confirm by phone.'),
    'reference' => $result['ref'],
    'when' => $result['when'],
    'when_iso' => $result['when_iso'],
    'email_sent' => (bool) $result['email_sent'],
    'calendar' => $result['calendar'],
]);
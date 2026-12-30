<?php
declare(strict_types=1);

/**
 * POST /api/contact.php  ->  JSON
 * Validates, rate limits, stores the enquiry, and emails it when CONTACT_EMAIL is set.
 */
require __DIR__ . '/../../app/bootstrap.php';

header('X-Content-Type-Options: nosniff');

if (!is_post()) {
    json_response(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

$raw = file_get_contents('php://input') ?: '';
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

/* ---- bot traps ----------------------------------------------------------- */
if (clean_text((string) ($data['website'] ?? ''), 200) !== '') {
    json_response(['ok' => true, 'message' => 'Thank you, your message has been received.']);
}
if (!csrf_valid((string) ($data['token'] ?? ''))) {
    json_response(['ok' => false, 'message' => 'Your session expired. Please reload the page and try again.'], 419);
}

$gate = (new RateLimit())->hit('contact:' . client_ip(), 6, 3600);
if (!$gate['allowed']) {
    json_response([
        'ok' => false,
        'message' => 'You have sent several messages already. Please call us instead on ' . Content::PHONES[0] . '.',
    ], 429);
}

/* ---- validation ---------------------------------------------------------- */
$errors = [];
$name = clean_text((string) ($data['name'] ?? ''), 80);
$phone = clean_text((string) ($data['phone'] ?? ''), 24);
$email = clean_text((string) ($data['email'] ?? ''), 120);
$interest = clean_text((string) ($data['interest'] ?? ''), 60);
$message = clean_text((string) ($data['message'] ?? ''), 2000);
$consent = ($data['consent'] ?? '') === '1' || ($data['consent'] ?? '') === true || ($data['consent'] ?? '') === 'on';

if (mb_strlen($name) < 2) {
    $errors['name'] = 'Please tell us your name.';
}
$digits = preg_replace('/\D+/', '', $phone) ?? '';
if (strlen($digits) < 9) {
    $errors['phone'] = 'Please add a phone number we can reach you on.';
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'That email address does not look right.';
}
if (!in_array($interest, Content::interests(), true)) {
    $errors['interest'] = 'Please choose what your message is about.';
}
if (mb_strlen($message) < 10) {
    $errors['message'] = 'Please add a few words about how we can help.';
}
if (!$consent) {
    $errors['consent'] = 'Please confirm we may contact you about this enquiry.';
}

if ($errors !== []) {
    json_response(['ok' => false, 'message' => 'Please check the highlighted fields.', 'errors' => $errors], 422);
}

$record = [
    'at' => date('c'),
    'name' => $name,
    'phone' => $phone,
    'email' => $email,
    'interest' => $interest,
    'message' => $message,
    'ip' => client_ip(),
    'agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 180),
];
storage_append('leads.jsonl', $record);

$mailed = false;
if (CONTACT_EMAIL !== '' && function_exists('mail')) {
    $subject = 'Website enquiry: ' . $interest;
    $body = "Name: {$name}\nPhone: {$phone}\nEmail: {$email}\nAbout: {$interest}\n\n{$message}\n";
    $headers = "From: " . SITE_NAME . " <no-reply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ">\r\n"
        . "Reply-To: " . ($email !== '' ? $email : 'no-reply@localhost') . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n";
    $mailed = @mail(CONTACT_EMAIL, $subject, $body, $headers);
}

json_response([
    'ok' => true,
    'message' => 'Thank you, ' . explode(' ', $name)[0] . '. Your message is with our team. '
        . 'If it is urgent, please call ' . Content::PHONES[0] . '.',
    'mailed' => $mailed,
]);
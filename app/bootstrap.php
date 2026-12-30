<?php
declare(strict_types=1);

/**
 * Bootstrap for The Helping Hands website.
 * No composer, no framework - plain PHP 8.1+ with the bundled runtime.
 */
define('BASE_PATH', dirname(__DIR__));
define('APP_VERSION', '1.0.0');

require_once __DIR__ . '/Env.php';
Env::load(BASE_PATH . '/.env');

/* ---- site constants (editable through .env) ------------------------------ */
define('SITE_NAME', Env::get('SITE_NAME', 'The Helping Hands'));
define('SITE_BASE', rtrim((string) Env::get('SITE_BASE', ''), '/'));   // '' = same folder
define('CHAT_MODEL', (string) Env::get('GROQ_MODEL', 'openai/gpt-oss-120b'));
define('CHAT_MODEL_FALLBACK', (string) Env::get('GROQ_MODEL_FALLBACK', 'openai/gpt-oss-20b'));
define('GROQ_API_KEY', (string) Env::get('GROQ_API_KEY', ''));
define('CONTACT_EMAIL', (string) Env::get('CONTACT_EMAIL', ''));
define('CHAT_ENABLED', Env::bool('CHAT_ENABLED', true));
define('CHAT_MODE', strtolower((string) Env::get('CHAT_MODE', 'auto')));   // auto | groq | local
define('APP_DEBUG', Env::bool('APP_DEBUG', false));

/* ---- appointment booking ------------------------------------------------ */
define('BOOKING_ENABLED', Env::bool('BOOKING_ENABLED', true));
define('BOOKING_MODE', strtolower((string) Env::get('BOOKING_MODE', 'auto')));   // auto|google|local
define('BOOKING_TZ', (string) Env::get('BOOKING_TIMEZONE', 'Asia/Karachi'));
define('BOOKING_SLOT', max(10, (int) Env::get('BOOKING_SLOT_MINUTES', '30')));
define('BOOKING_OPEN', (string) Env::get('BOOKING_OPEN', '09:00'));
define('BOOKING_CLOSE', (string) Env::get('BOOKING_CLOSE', '18:00'));
define('BOOKING_DAYS', (string) Env::get('BOOKING_DAYS', 'mon,tue,wed,thu,fri,sat'));
define('BOOKING_LEAD_HOURS', max(0, (int) Env::get('BOOKING_LEAD_HOURS', '3')));
define('BOOKING_HORIZON', max(1, (int) Env::get('BOOKING_HORIZON_DAYS', '14')));
define('BOOKING_LOCATION', (string) Env::get('BOOKING_LOCATION', 'Dastagir Block-9, Federal B Area, Karachi'));
define('GOOGLE_SA_JSON', (string) Env::get('GOOGLE_SA_JSON', ''));
define('GOOGLE_CALENDAR_ID', (string) Env::get('GOOGLE_CALENDAR_ID', ''));

/* ---- outgoing mail ------------------------------------------------------ */
define('SMTP_HOST', (string) Env::get('SMTP_HOST', ''));
define('SMTP_PORT', (int) Env::get('SMTP_PORT', '465'));
define('SMTP_SECURE', strtolower((string) Env::get('SMTP_SECURE', 'ssl')));      // ssl|tls|none
define('SMTP_USER', (string) Env::get('SMTP_USER', ''));
define('SMTP_PASS', (string) Env::get('SMTP_PASS', ''));
define('MAIL_FROM', (string) Env::get('MAIL_FROM', ''));
define('MAIL_FROM_NAME', (string) Env::get('MAIL_FROM_NAME', 'The Helping Hands'));
define('NOTIFY_EMAIL', (string) Env::get('NOTIFY_EMAIL', ''));
define('ADMIN_PASSWORD', (string) Env::get('ADMIN_PASSWORD', ''));

date_default_timezone_set('Asia/Karachi');
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/Content.php';
require_once __DIR__ . '/Knowledge.php';
require_once __DIR__ . '/Groq.php';
require_once __DIR__ . '/LocalBrain.php';
require_once __DIR__ . '/RateLimit.php';
require_once __DIR__ . '/GoogleCalendar.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/Booking.php';
require_once __DIR__ . '/BookingTools.php';

/* ---- runtime hygiene ------------------------------------------------------ */
if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = (($_SERVER['HTTPS'] ?? '') === 'on')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}
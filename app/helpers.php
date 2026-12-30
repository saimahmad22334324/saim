<?php
declare(strict_types=1);

/** Escape for HTML output. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Versioned asset URL, e.g. asset('css/style.css') => /assets/css/style.css?v=1.2 */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = BASE_PATH . '/public/assets/' . $path;
    if (!is_file($file)) {
        $file = BASE_PATH . '/assets/' . $path;
    }
    $stamp = is_file($file) ? (string) filemtime($file) : (string) APP_VERSION;
    return rtrim(SITE_BASE, '/') . '/assets/' . $path . '?v=' . $stamp;
}

/** URL relative to the public document root. */
function url(string $path = '/'): string
{
    return rtrim(SITE_BASE, '/') . '/' . ltrim($path, '/');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** @param array<string,mixed> $payload */
function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function client_ip(): string
{
    $candidates = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
    foreach ($candidates as $key) {
        $raw = $_SERVER[$key] ?? '';
        if ($raw !== '') {
            $first = trim(explode(',', (string) $raw)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
    }
    return '0.0.0.0';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return (string) $_SESSION['csrf'];
}

function csrf_valid(?string $token): bool
{
    return is_string($token) && $token !== '' && hash_equals((string) ($_SESSION['csrf'] ?? ''), $token);
}

/**
 * Trim + collapse whitespace + hard length cap. Keeps user input safe for logging.
 */
function clean_text(?string $value, int $max = 2000): string
{
    $value = (string) $value;
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    $value = trim(preg_replace('/[ \t]+/', ' ', $value) ?? '');
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }
    return substr($value, 0, $max);
}

/** Append one JSON line to a storage log. */
function storage_append(string $file, array $data): void
{
    $dir = BASE_PATH . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $line = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    @file_put_contents($dir . '/' . $file, $line, FILE_APPEND | LOCK_EX);
}

/** Phone number formatted for tel: links (Pakistan friendly). */
function tel_href(string $phone): string
{
    $digits = preg_replace('/[^0-9+]/', '', $phone) ?? '';
    if (str_starts_with($digits, '0')) {
        $digits = '+92' . substr($digits, 1);
    }
    return 'tel:' . $digits;
}
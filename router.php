<?php
declare(strict_types=1);

/**
 * Router for the PHP built-in server:
 *   php -S 127.0.0.1:8080 -t public router.php
 * Static files are served as-is, everything else goes to public/index.php.
 */
$root = __DIR__ . '/public';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = realpath($root . $path);

if ($file !== false && str_starts_with($file, realpath($root) . DIRECTORY_SEPARATOR) && is_file($file)) {
    if (str_ends_with($file, '.php')) {
        require $file;
        return true;
    }
    $types = [
        'html' => 'text/html; charset=utf-8',
        'htm' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'xml' => 'application/xml; charset=utf-8',
        'svg' => 'image/svg+xml',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
        'txt' => 'text/plain; charset=utf-8',
        'webmanifest' => 'application/manifest+json',
    ];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: public, max-age=604800');
    readfile($file);
    return true;
}

require $root . '/index.php';
return true;
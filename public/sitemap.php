<?php
declare(strict_types=1);

/** Dynamic sitemap - uses SITE_BASE so it stays correct in a sub-folder. */
require __DIR__ . '/../app/bootstrap.php';
header('Content-Type: application/xml; charset=utf-8');

$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$https = (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$origin = ($https ? 'https://' : 'http://') . $host . rtrim(SITE_BASE, '/');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc><?= e($origin . '/') ?></loc>
    <changefreq>monthly</changefreq>
    <priority>1.0</priority>
  </url>
</urlset>
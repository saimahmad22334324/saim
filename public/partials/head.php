<?php
declare(strict_types=1);
/** @var string $title */
$title = SITE_NAME . ' - ' . Content::SUFFIX . ' in Karachi | Hope. Healing. Recovery.';
$description = 'The Helping Hands Rehabilitation Center in Karachi provides compassionate, '
    . 'patient-centered addiction treatment, counseling, psychiatric support and family guidance.';
$phones = Content::PHONES;
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($description) ?>">
<meta name="theme-color" content="#0b1c7c">
<meta name="robots" content="index,follow">
<link rel="canonical" href="<?= e(url('/')) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<meta property="og:image" content="<?= e(asset('img/hero.jpg')) ?>">
<meta name="twitter:card" content="summary_large_image">

<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= e(asset('img/apple-touch-icon.png')) ?>">
<link rel="mask-icon" href="<?= e(asset('img/favicon.svg')) ?>" color="#0b1c7c">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preload" as="image" href="<?= e(asset('img/hero.jpg')) ?>">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,300..700;1,9..144,300..600&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
<noscript>
  <style>
    [data-reveal], [data-split] .word__in { opacity: 1 !important; transform: none !important; }
    .loader { display: none !important; }
  </style>
</noscript>
<script>
  /* safety net: if the main script fails to boot, never leave content hidden */
  window.setTimeout(function () {
    if (!document.body || !document.body.classList.contains('is-ready')) {
      document.documentElement.classList.add('reveal-all');
      var loader = document.getElementById('loader');
      if (loader) { loader.classList.add('is-done'); }
    }
  }, 4200);
</script>

<script type="application/ld+json">
<?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'MedicalClinic',
    'name' => Content::NAME . ' ' . Content::SUFFIX,
    'description' => $description,
    'address' => [
        '@type' => 'PostalAddress',
        'streetAddress' => 'Dastagir Block-9, Federal B Area',
        'addressLocality' => 'Karachi',
        'addressCountry' => 'PK',
    ],
    'telephone' => ['+92' . substr(preg_replace('/\D/', '', $phones[0]), 1), '+92' . substr(preg_replace('/\D/', '', $phones[1]), 1)],
    'medicalSpecialty' => ['Psychiatric', 'AddictionMedicine'],
    'availableService' => array_map(static fn (array $s): array => ['@type' => 'MedicalTherapy', 'name' => $s['title']], Content::services()),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
</script>
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>

<!-- page furniture: loader, cursor, grain, progress -->
<div class="loader" id="loader" aria-hidden="true">
  <div class="loader__inner">
    <span class="loader__plate">
      <img src="<?= e(asset('img/logo-mark.svg')) ?>" alt="<?= e(Content::NAME) ?>" width="1060" height="700">
    </span>
    <p class="loader__word"><?= e(Content::NAME) ?></p>
    <div class="loader__bar"><span id="loaderBar"></span></div>
    <p class="loader__hint"><?= e(Content::TAGLINE) ?></p>
  </div>
</div>

<div class="cursor-dot" id="cursorDot" aria-hidden="true"></div>
<div class="cursor-ring" id="cursorRing" aria-hidden="true"></div>
<div class="grain" aria-hidden="true"></div>
<div class="scroll-progress" aria-hidden="true"><span id="scrollProgress"></span></div>
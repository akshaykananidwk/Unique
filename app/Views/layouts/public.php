<?php
use App\Core\Settings;

$businessName = (string)Settings::get('business_name', 'Krishna Print');
$brandColor = (string)Settings::get('brand_color', '#0d6efd');
$waNumber = normalize_phone((string)Settings::get('business_whatsapp', '')) ?? '';
$logo = (string)Settings::get('business_logo', '');
$cartCount = count($_SESSION['cart'] ?? []);
?>
<!DOCTYPE html>
<html lang="<?= e(str_replace('_', '-', (string)Settings::get('site_lang', 'gu'))) ?>" data-bs-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php // Title, description, canonical, Open Graph, Twitter and JSON-LD all come from
// App\Core\Seo — one place, so no page can go out without them. ?>
<?= \App\Core\Seo::render() ?>
<link rel="stylesheet" href="<?= e(asset_url('vendor/bootstrap/bootstrap.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('vendor/bootstrap-icons/bootstrap-icons.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('css/app.css')) ?>">
<?php // The hero takes its colour from the brand setting, so how much the white text on it
// needs darkening depends on what the shop chose. Worked out here, not guessed in CSS. ?>
<style>:root{--kp-brand:<?= e($brandColor) ?>;--kp-hero-scrim:<?= e((string)hero_scrim($brandColor)) ?>}</style>
<?php $favicon = (string)Settings::get('business_favicon', ''); ?>
<?php if ($favicon): ?>
  <link rel="icon" href="<?= e(upload_url($favicon)) ?>">
<?php else: ?>
  <link rel="icon" href="<?= e(asset_url('img/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="icon" href="<?= e(base_url('favicon.ico')) ?>" sizes="32x32">
  <link rel="apple-touch-icon" href="<?= e(asset_url('img/apple-touch-icon.png')) ?>">
<?php endif; ?>
<link rel="manifest" href="<?= e(base_url('site.webmanifest')) ?>">
<meta name="theme-color" content="<?= e($brandColor) ?>">
<?= \App\Core\Analytics::head() ?>
</head>
<body class="public-body">
<a class="visually-hidden-focusable kp-skip" href="#main">Skip to content</a>
<nav class="navbar navbar-expand-md bg-body border-bottom sticky-top">
  <div class="container">
    <a class="navbar-brand fw-bold d-flex align-items-center gap-2" style="color:var(--kp-brand)" href="<?= e(base_url()) ?>">
      <?php if ($logo): ?><img src="<?= e(upload_url($logo)) ?>" alt="" height="32"><?php endif; ?>
      <?= e($businessName) ?>
    </a>
    <button class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#pubnav"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="pubnav">
      <ul class="navbar-nav ms-auto align-items-md-center gap-md-2">
        <li class="nav-item"><a class="nav-link" href="<?= e(base_url('products')) ?>">Products</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= e(base_url('my-orders')) ?>">Track Order</a></li>
        <li class="nav-item"><a class="btn btn-outline-primary btn-sm position-relative" href="<?= e(base_url('cart')) ?>">
          <i class="bi bi-cart3"></i> Cart
          <?php if ($cartCount): ?><span class="badge bg-danger rounded-pill"><?= $cartCount ?></span><?php endif; ?>
        </a></li>
        <li class="nav-item"><a class="btn btn-primary btn-sm" href="<?= e(base_url('products')) ?>">Order Now</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= e(admin_url('login')) ?>" title="Staff login"><i class="bi bi-box-arrow-in-right"></i> Login</a></li>
      </ul>
    </div>
  </div>
</nav>
<main class="public-main" id="main" tabindex="-1">
  <div class="container py-3">
    <?php foreach ((array)flash() as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
        <?= e($f['message']) ?>
        <button class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endforeach; ?>
  </div>
  <?= $content ?>
</main>
<footer class="border-top py-4 mt-5">
  <div class="container small text-muted d-md-flex justify-content-between">
    <?php
    // A line is printed only when there is something on it — a bare "Phone:" with
    // nothing after it is how a site looks unfinished.
    $fTag = (string)Settings::get('business_tagline', '');
    $fWhere = trim((string)Settings::get('business_address', '') . ' ' . (string)Settings::get('business_city', ''));
    $fPhone = (string)Settings::get('business_phone', '');
    ?>
    <div>
      <strong><?= e($businessName) ?></strong><?= $fTag !== '' ? ' — ' . e($fTag) : '' ?><br>
      <?php if ($fWhere !== ''): ?><?= e($fWhere) ?><br><?php endif; ?>
      <?php if ($fPhone !== ''): ?>Phone: <a href="tel:<?= e($fPhone) ?>"><?= e($fPhone) ?></a><?php endif; ?>
    </div>
    <div class="mt-3 mt-md-0 d-flex flex-column gap-1">
      <a href="<?= e(base_url('track')) ?>">Track your order</a>
      <a href="<?= e(base_url('privacy-policy')) ?>">Privacy Policy</a>
      <a href="<?= e(base_url('terms')) ?>">Terms &amp; Conditions</a>
    </div>
  </div>
</footer>
<?php if ($waNumber): ?>
<a class="wa-float" target="_blank" rel="noopener" href="https://wa.me/<?= e($waNumber) ?>" title="Chat on WhatsApp"><i class="bi bi-whatsapp"></i></a>
<?php endif; ?>
<script src="<?= e(asset_url('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script>window.KP={csrf:'<?= e(App\Core\Csrf::token()) ?>',base:'<?= e(rtrim(base_url(), '/')) ?>',countryCode:'<?= e((string)Settings::get('wa_country_code', '91')) ?>'};</script>
<script src="<?= e(asset_url('js/public.js')) ?>" defer></script>
<?php // Turnstile / reCAPTCHA, printed only on a page that has a form to protect and
// only when the shop has entered a key. ?>
<?= str_contains((string)$content, 'name="' . \App\Core\Captcha::HONEYPOT . '"') ? \App\Core\Captcha::script() : '' ?>
<?= \App\Core\Analytics::banner() ?>
</body>
</html>

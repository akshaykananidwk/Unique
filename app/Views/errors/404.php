<?php
/**
 * Not Found.
 *
 * Self-contained on purpose: abort() includes this file directly, from the public site
 * and from the admin alike, and a 404 that depends on the layout is a 404 that can turn
 * into a 500. Everything it needs is inline.
 *
 * It is a page, not a dead end. Somebody landing here came from a search result, an old
 * printed card or a mistyped job number, so it offers the four things they might
 * actually have wanted.
 */
use App\Core\Settings;

$brand = class_exists(Settings::class) ? (string)Settings::get('business_name', 'Krishna Print') : 'Krishna Print';
$color = class_exists(Settings::class) ? (string)Settings::get('brand_color', '#0d6efd') : '#0d6efd';
$wa = class_exists(Settings::class) ? normalize_phone((string)Settings::get('business_whatsapp', '')) : null;
$home = function_exists('base_url') ? rtrim(base_url(), '/') : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Page not found — <?= e($brand) ?></title>
<meta name="robots" content="noindex, follow">
<link rel="icon" href="<?= e($home) ?>/assets/img/favicon.svg" type="image/svg+xml">
<link rel="icon" href="<?= e($home) ?>/favicon.ico" sizes="32x32">
<style>
  :root { --brand: <?= e($color) ?>; --ink: #1d2433; --muted: #596273; --line: #dfe3ea; --bg: #f6f7f9; --card: #fff; }
  @media (prefers-color-scheme: dark) {
    :root { --ink: #e8ecf4; --muted: #a3acbd; --line: #333a49; --bg: #14181f; --card: #1c212b; }
  }
  * { box-sizing: border-box }
  body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; margin: 0;
         background: var(--bg); color: var(--ink); min-height: 100vh;
         display: flex; align-items: center; justify-content: center; padding: 16px; line-height: 1.55 }
  .card { background: var(--card); border: 1px solid var(--line); border-radius: 16px;
          max-width: 34rem; width: 100%; padding: 2rem 1.5rem; text-align: center }
  .mark { width: 64px; height: 64px; margin: 0 auto .75rem }
  .code { font-size: .8rem; letter-spacing: .14em; text-transform: uppercase; color: var(--muted); margin: 0 }
  h1 { font-size: 1.6rem; margin: .35rem 0 .5rem }
  p { color: var(--muted); margin: 0 auto 1.4rem; max-width: 28rem }
  .links { display: flex; flex-wrap: wrap; gap: .6rem; justify-content: center }
  a.btn { display: inline-block; padding: .6rem 1.1rem; border-radius: 9px; text-decoration: none;
          border: 1px solid var(--line); color: var(--ink); font-size: .95rem; background: transparent }
  a.btn:hover, a.btn:focus-visible { border-color: var(--brand); color: var(--brand) }
  a.btn.primary { background: var(--brand); border-color: var(--brand); color: #fff }
  a.btn.primary:hover, a.btn.primary:focus-visible { filter: brightness(1.08); color: #fff }
  a:focus-visible { outline: 3px solid var(--brand); outline-offset: 2px }
  .foot { margin-top: 1.5rem; font-size: .85rem; color: var(--muted) }
</style>
</head>
<body>
  <main class="card">
    <svg class="mark" viewBox="0 0 100 100" aria-hidden="true">
      <rect width="100" height="100" rx="22" fill="<?= e($color) ?>"/>
      <g opacity="0.84">
        <circle cx="39.5" cy="42.5" r="20" fill="#00aeef"/>
        <circle cx="60.5" cy="42.5" r="20" fill="#ec008c"/>
        <circle cx="50" cy="63.5" r="20" fill="#fff200"/>
      </g>
    </svg>
    <p class="code">Error 404</p>
    <h1>This page is not here</h1>
    <?php
    // The router's own "Page not found." says nothing the heading has not already said.
    // A message worth printing is one a controller wrote for this particular case.
    $generic = ['', 'Page not found.', 'Not found.', 'Error 404'];
    $message = trim((string)($error_message ?? ''));
    ?>
    <p><?= in_array($message, $generic, true)
        ? 'The link may be old, or the address may have a letter out of place. Nothing is lost — try one of these.'
        : e($message) ?></p>
    <div class="links">
      <a class="btn primary" href="<?= e($home) ?>/">Home</a>
      <a class="btn" href="<?= e($home) ?>/products">See rates</a>
      <a class="btn" href="<?= e($home) ?>/track">Track an order</a>
      <?php if ($wa): ?>
        <a class="btn" href="https://wa.me/<?= e($wa) ?>" rel="noopener">Ask on WhatsApp</a>
      <?php endif; ?>
    </div>
    <p class="foot"><?= e($brand) ?></p>
  </main>
</body>
</html>

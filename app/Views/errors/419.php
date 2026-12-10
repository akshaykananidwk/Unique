<?php
/**
 * The login ended while a form was open.
 *
 * The old version of this page said "Security token mismatch", offered history.back(),
 * and left it there. Neither half was any use: the words mean nothing to a shopkeeper,
 * and going back lands on a form whose token is still stale, so the next Save fails the
 * same way. Meanwhile twenty minutes of typing is sitting in the browser with nothing
 * saying so.
 *
 * This page says what happened in plain words, says the typing is safe, and gives the
 * one thing that actually fixes it: sign in again.
 */
use App\Core\Settings;

$brand = class_exists(Settings::class) ? (string)Settings::get('business_name', 'Krishna Print') : 'Krishna Print';
$color = class_exists(Settings::class) ? (string)Settings::get('brand_color', '#0d6efd') : '#0d6efd';
$home = function_exists('admin_url') ? rtrim(admin_url(), '/') : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Signed out — <?= e($brand) ?></title>
<meta name="robots" content="noindex, nofollow">
<style>
  :root { --brand: <?= e($color) ?>; --ink: #1d2433; --muted: #596273; --line: #dfe3ea; --bg: #f6f7f9; --card: #fff; }
  @media (prefers-color-scheme: dark) {
    :root { --ink: #e8ecf4; --muted: #a3acbd; --line: #333a49; --bg: #14181f; --card: #1c212b; }
  }
  * { box-sizing: border-box }
  body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; margin: 0;
         background: var(--bg); color: var(--ink); min-height: 100vh; line-height: 1.55;
         display: flex; align-items: center; justify-content: center; padding: 16px }
  .card { background: var(--card); border: 1px solid var(--line); border-radius: 16px;
          max-width: 34rem; width: 100%; padding: 1.75rem 1.5rem }
  h1 { font-size: 1.45rem; margin: 0 0 .5rem }
  p { color: var(--muted); margin: 0 0 1rem }
  .keep { background: color-mix(in srgb, #198754 10%, transparent); border-left: 4px solid #198754;
          border-radius: 8px; padding: .7rem .9rem; margin-bottom: 1.2rem; color: var(--ink) }
  .keep strong { display: block; margin-bottom: .15rem }
  .links { display: flex; flex-wrap: wrap; gap: .6rem }
  a.btn { display: inline-block; padding: .6rem 1.15rem; border-radius: 9px; text-decoration: none;
          border: 1px solid var(--line); color: var(--ink); font-size: .95rem }
  a.btn.primary { background: var(--brand); border-color: var(--brand); color: #fff }
  a.btn:hover { border-color: var(--brand) }
  a:focus-visible { outline: 3px solid var(--brand); outline-offset: 2px }
  .why { font-size: .85rem; color: var(--muted); margin-top: 1.3rem; padding-top: .9rem; border-top: 1px solid var(--line) }
</style>
</head>
<body>
  <main class="card">
    <h1>You have been signed out</h1>
    <p>
      This happens when a page has been left open a long time. It is not a mistake you made,
      and nothing has been broken.
    </p>

    <?php // The whole point of this page: say the typing is safe before they panic. ?>
    <div class="keep">
      <strong>If you were in the middle of an order, it is still here.</strong>
      Sign in again and open New Order — what you had typed will be offered back to you.
    </div>

    <div class="links">
      <a class="btn primary" href="<?= e($home) ?>/login">Sign in again</a>
      <a class="btn" href="<?= e($home) ?>">Go to the dashboard</a>
    </div>

    <p class="why">
      If this keeps happening after a short time, tell whoever looks after the system: the
      idle timeout under Settings may be set low, or the server may be clearing logins
      early.
    </p>
  </main>
</body>
</html>

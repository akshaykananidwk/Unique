<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Google Analytics and Search Console, and the consent that gates them.
 *
 * The banner is not decoration. GA4 sets cookies and sends a visitor's behaviour to
 * Google, which under the GDPR and India's DPDP Act needs the person's agreement first.
 * So nothing analytics-related is printed until they have said yes:
 *
 *   no choice yet  → the tag is not on the page at all, and the banner shows
 *   accepted       → the tag loads, this visit and the next
 *   declined       → the tag never loads, and the banner does not come back
 *
 * The Search Console verification tag is different: it carries no cookie and identifies
 * nobody, so it goes out regardless — without it the site cannot be verified.
 */
class Analytics
{
    public const COOKIE = 'kp_consent';

    public static function measurementId(): string
    {
        return trim((string)Settings::get('ga4_measurement_id', ''));
    }

    public static function searchConsoleTag(): string
    {
        return trim((string)Settings::get('search_console_token', ''));
    }

    public static function bannerEnabled(): bool
    {
        return Settings::getBool('cookie_banner_enabled', true);
    }

    /** What this visitor has already decided: 'accepted', 'declined' or '' for neither. */
    public static function consent(): string
    {
        $v = (string)($_COOKIE[self::COOKIE] ?? '');
        return in_array($v, ['accepted', 'declined'], true) ? $v : '';
    }

    /** Head block: Search Console always, GA4 only once it is allowed. */
    public static function head(): string
    {
        $out = [];
        $token = self::searchConsoleTag();
        if ($token !== '') {
            $out[] = '<meta name="google-site-verification" content="' . e($token) . '">';
        }
        $id = self::measurementId();
        if ($id !== '' && self::consent() === 'accepted') {
            // Loaded only here, so a visitor who said no never fetches it at all.
            $out[] = '<link rel="preconnect" href="https://www.googletagmanager.com" crossorigin>';
            $out[] = '<script async src="https://www.googletagmanager.com/gtag/js?id=' . e($id) . '"></script>';
            $out[] = '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}'
                . 'gtag("js",new Date());gtag("config","' . e($id) . '",{anonymize_ip:true});</script>';
        }
        return implode("\n", $out);
    }

    /**
     * The banner itself, printed at the end of the body.
     *
     * Accept and Decline are given equal weight: a Decline hidden behind a link is not a
     * free choice, and regulators have said so.
     */
    public static function banner(): string
    {
        if (!self::bannerEnabled() || self::consent() !== '' || self::measurementId() === '') {
            return '';
        }
        $privacy = e(base_url('privacy-policy'));
        return <<<HTML
<div class="kp-consent" id="kpConsent" role="dialog" aria-live="polite"
     aria-label="Cookies on this website">
  <div class="kp-consent-text">
    <strong>Cookies</strong>
    <p>We use Google Analytics to see which pages people find useful. Nothing is stored
       until you agree, and we never sell what we collect.
       <a href="{$privacy}">Read the privacy policy</a>.</p>
  </div>
  <div class="kp-consent-actions">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-consent="declined">Decline</button>
    <button type="button" class="btn btn-primary btn-sm" data-consent="accepted">Accept</button>
  </div>
</div>
HTML;
    }

    /**
     * Record the visitor's answer.
     *
     * A year, which is the longest most guidance treats as reasonable before asking again.
     */
    public static function remember(string $choice): void
    {
        $choice = $choice === 'accepted' ? 'accepted' : 'declined';
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        setcookie(self::COOKIE, $choice, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => $secure,
            'httponly' => false, // the page reads it to keep the banner down
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $choice;
    }
}

<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Spam protection for the forms anyone on the internet can reach.
 *
 * Three layers, because one is never enough and the cheap ones catch most of it:
 *
 *   1. A honeypot — a field a person never sees and never fills. A script fills every
 *      field it finds, so anything with a value here is not a person. Costs nothing and
 *      stops the bulk of it.
 *   2. A timer — the form records when it was opened. A person takes several seconds to
 *      fill in a name and a number; a script posts in under one.
 *   3. Cloudflare Turnstile or Google reCAPTCHA v3, when the shop has put a key in.
 *      Both are optional: with no key the first two layers still work, so a shop that
 *      never configures anything is not locked out of its own checkout.
 *
 * Only the *site* key ever reaches the browser. The secret key stays here and is sent
 * from this server to the verifier, never printed into a page.
 */
class Captcha
{
    public const HONEYPOT = 'kp_website';   // a name a bot will want to fill
    public const TIMESTAMP = 'kp_started';

    public static function provider(): string
    {
        $p = (string)Settings::get('captcha_provider', 'none');
        return in_array($p, ['turnstile', 'recaptcha'], true) && self::siteKey() !== '' ? $p : 'none';
    }

    public static function siteKey(): string
    {
        return trim((string)Settings::get('captcha_site_key', ''));
    }

    private static function secretKey(): string
    {
        return trim((string)Settings::get('captcha_secret_key', ''));
    }

    /** The hidden fields. Printed inside every public form, whatever the provider. */
    public static function fields(): string
    {
        $hp = e(self::HONEYPOT);
        $ts = e(self::TIMESTAMP);
        $now = time();
        // aria-hidden and tabindex keep it away from screen readers and the tab key, so
        // it is invisible to a person using the keyboard as well as to one using a mouse.
        $out = '<div class="kp-hp" aria-hidden="true">'
             . '<label for="' . $hp . '">Leave this empty</label>'
             . '<input type="text" id="' . $hp . '" name="' . $hp . '" tabindex="-1" autocomplete="off" value="">'
             . '</div>'
             . '<input type="hidden" name="' . $ts . '" value="' . $now . '">';

        if (self::provider() === 'turnstile') {
            $out .= '<div class="cf-turnstile my-2" data-sitekey="' . e(self::siteKey()) . '" data-theme="auto"></div>';
        } elseif (self::provider() === 'recaptcha') {
            $out .= '<input type="hidden" name="g-recaptcha-response" value="">';
        }
        return $out;
    }

    /** The provider's script tag, printed once per page that carries a form. */
    public static function script(): string
    {
        return match (self::provider()) {
            'turnstile' => '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>',
            'recaptcha' => '<script src="https://www.google.com/recaptcha/api.js?render=' . e(self::siteKey()) . '"></script>'
                . '<script>grecaptcha.ready(function(){grecaptcha.execute("' . e(self::siteKey()) . '",{action:"submit"})'
                . '.then(function(t){document.querySelectorAll(\'input[name="g-recaptcha-response"]\')'
                . '.forEach(function(i){i.value=t})})});</script>',
            default => '',
        };
    }

    /**
     * Is this submission from a person?
     *
     * @return array{ok:bool,error?:string}
     */
    public static function check(): array
    {
        if (($_POST[self::HONEYPOT] ?? '') !== '') {
            return ['ok' => false, 'error' => 'This form could not be submitted. Please try again.'];
        }

        $minSeconds = Settings::getInt('form_min_seconds', 3);
        $started = (int)($_POST[self::TIMESTAMP] ?? 0);
        if ($minSeconds > 0 && $started > 0) {
            $elapsed = time() - $started;
            // Too fast is a script. Too slow is a page left open all day, where the real
            // risk is a stale CSRF token — which Csrf::check() deals with, not this.
            if ($elapsed < $minSeconds) {
                return ['ok' => false, 'error' => 'That was submitted very quickly. Please check the form and send it again.'];
            }
        }

        $provider = self::provider();
        if ($provider === 'none') {
            return ['ok' => true];
        }
        $secret = self::secretKey();
        if ($secret === '') {
            // A site key with no secret cannot be verified. Letting it through quietly
            // would be worse than saying so in the log and carrying on.
            Logger::file('captcha', 'Site key is set but the secret key is empty — submission allowed unverified.');
            return ['ok' => true];
        }

        $token = (string)($provider === 'turnstile'
            ? ($_POST['cf-turnstile-response'] ?? '')
            : ($_POST['g-recaptcha-response'] ?? ''));
        if ($token === '') {
            return ['ok' => false, 'error' => 'Please complete the "I am not a robot" check and try again.'];
        }

        $url = $provider === 'turnstile'
            ? 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
            : 'https://www.google.com/recaptcha/api/siteverify';
        $result = self::verify($url, $secret, $token);

        if ($result === null) {
            // The verifier could not be reached. Refusing the order would cost the shop a
            // real customer because of somebody else's outage; let it through and say so.
            Logger::file('captcha', 'Could not reach ' . $provider . ' — submission allowed unverified.');
            return ['ok' => true];
        }
        if (empty($result['success'])) {
            return ['ok' => false, 'error' => 'The robot check did not pass. Please reload the page and try again.'];
        }
        // reCAPTCHA v3 scores rather than passes: below 0.3 is almost certainly a script.
        if ($provider === 'recaptcha' && isset($result['score']) && (float)$result['score'] < 0.3) {
            return ['ok' => false, 'error' => 'The robot check did not pass. Please reload the page and try again.'];
        }
        return ['ok' => true];
    }

    /** @return array<string,mixed>|null null when the verifier could not be reached */
    private static function verify(string $url, string $secret, string $token): ?array
    {
        $body = http_build_query([
            'secret' => $secret,
            'response' => $token,
            'remoteip' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        ]);
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
            ]);
            $raw = curl_exec($ch);
            $failed = $raw === false;
            curl_close($ch);
            if ($failed) {
                return null;
            }
        } else {
            $raw = @file_get_contents($url, false, stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                    'content' => $body,
                    'timeout' => 8,
                ],
            ]));
            if ($raw === false) {
                return null;
            }
        }
        $decoded = json_decode((string)$raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}

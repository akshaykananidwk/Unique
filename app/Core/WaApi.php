<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Client for the Krishna AI WhatsApp API (v1).
 *
 * The older api.php took a key and a number in the body and did nothing else. This one is
 * a proper account: devices you create, a QR to link a phone, a send endpoint, and a
 * webhook for replies. Everything here runs on the SERVER — the master key is never put
 * on a page, because anyone could read it there.
 *
 * Settings used (all under the "whatsapp" group):
 *   wa_provider    "v1" to use this, anything else keeps the old api.php path
 *   wa_api_base    https://bulk.akdwk.in/api/v1/
 *   wa_master_key  mk_… — stored encrypted
 *   wa_device_id   the v1 device this shop sends from (NOT wa_session_id, which
 *                  belongs to the old api.php and holds a plain phone number)
 */
class WaApi
{
    public const DEFAULT_BASE = 'https://bulk.akdwk.in/api/v1/';

    /** Is this shop set up to use the v1 API? */
    public static function active(): bool
    {
        return (string)Settings::get('wa_provider', 'legacy') === 'v1'
            && self::key() !== '';
    }

    public static function key(): string
    {
        return trim((string)Settings::get('wa_master_key', ''));
    }

    public static function base(): string
    {
        $base = trim((string)Settings::get('wa_api_base', self::DEFAULT_BASE));
        return rtrim($base !== '' ? $base : self::DEFAULT_BASE, '/') . '/';
    }

    /**
     * The linked v1 device.
     *
     * Kept apart from wa_session_id on purpose: the old api.php put a phone number in
     * that one, and feeding a phone number to device_status.php only ever produces
     * "No device with this session_id on your account".
     */
    public static function sessionId(): string
    {
        return trim((string)Settings::get('wa_device_id', ''));
    }

    /**
     * One call to the API.
     *
     * Never throws: a dead network is an ordinary outcome for a shop on a village line,
     * and every caller here has something sensible to show instead.
     *
     * @return array{ok:bool, data:array, error:string, code:string, http:int, raw:string}
     */
    public static function call(string $file, array $data = [], string $method = 'GET', int $timeout = 45): array
    {
        $key = self::key();
        if ($key === '') {
            return self::fail('no_key', 'The WhatsApp master key is not set. Settings → WhatsApp.');
        }
        $url = self::base() . ltrim($file, '/');
        if ($method === 'GET' && $data) {
            $url .= '?' . http_build_query($data);
        }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $key,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($data, JSON_UNESCAPED_UNICODE);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0) {
            return self::fail('unreachable', 'Could not reach the WhatsApp server: ' . $error);
        }

        // Keep what actually came back. When a shop says "messages are not going", the
        // single most useful thing is the server's own words, and summarising them away
        // leaves nobody with anything to act on.
        $rawBody = trim((string)$raw);
        $body = json_decode($rawBody, true);
        if (!is_array($body)) {
            return self::fail(
                'bad_answer',
                'The WhatsApp server sent something that is not JSON (HTTP ' . $http . ').',
                $http,
                $rawBody
            );
        }

        // Different endpoints on this API have answered with "success", with true, and with
        // a plain `success` key. Treating anything but the exact string "success" as a
        // failure marked real sends as failed, so the queue retried them and the shop got
        // the same message three times — or gave up on a message that had gone.
        $flag = $body['status'] ?? $body['success'] ?? null;
        $ok = match (true) {
            $flag === true, $flag === 1 => true,
            $flag === false, $flag === 0 => false,
            is_string($flag) => in_array(strtolower($flag), ['success', 'ok', 'true', 'sent', 'queued', '1'], true),
            // No flag at all: go by HTTP, which is what the protocol is for.
            $flag === null => $http >= 200 && $http < 300,
            default => false,
        };

        if (!$ok) {
            return [
                'ok' => false,
                'data' => is_array($body['data'] ?? null) ? $body['data'] : [],
                'error' => (string)($body['message'] ?? $body['error'] ?? 'The WhatsApp server refused that.'),
                'code' => (string)($body['code'] ?? 'error'),
                'http' => $http,
                'raw' => $rawBody,
            ];
        }
        return [
            'ok' => true,
            'data' => is_array($body['data'] ?? null) ? $body['data'] : [],
            'error' => '',
            'code' => '',
            'http' => $http,
            'raw' => $rawBody,
        ];
    }

    private static function fail(string $code, string $message, int $http = 0, string $raw = ''): array
    {
        return ['ok' => false, 'data' => [], 'error' => $message, 'code' => $code, 'http' => $http, 'raw' => $raw];
    }

    // ------------------------------------------------------------------ account & devices

    public static function account(): array
    {
        return self::call('account.php');
    }

    public static function devices(): array
    {
        return self::call('devices.php');
    }

    /**
     * Forget the remembered device state.
     *
     * Called whenever the device itself changes — connected, logged out, deleted — so the
     * panel shows the new state at once instead of a minute of the old one.
     */
    public static function forgetDeviceState(): void
    {
        Settings::set('wa_device_state_cache', '', 'whatsapp');
    }

    /** Make a new device slot. Its session_id is ours to keep — it is never reissued. */
    public static function deviceCreate(): array
    {
        return self::call('device_create.php', [], 'POST');
    }

    /** The QR to put on screen. Ask again every three seconds until state is connected. */
    public static function deviceQr(string $sessionId): array
    {
        return self::call('device_qr.php', ['session_id' => $sessionId]);
    }

    public static function deviceStatus(string $sessionId, int $timeout = 45): array
    {
        return self::call('device_status.php', ['session_id' => $sessionId], 'GET', $timeout);
    }

    /**
     * The device's state, remembered for a minute.
     *
     * The status panel asks on every page load, and a settings page that sits there for
     * forty-five seconds because the API is down is worse than one that is briefly out of
     * date. A minute is short enough that scanning a QR and reloading shows the change.
     *
     * @return array{ok:bool, data:array, error:string, code:string, http:int, raw:string}
     */
    public static function deviceStatusCached(string $sessionId): array
    {
        $key = 'wa_device_state_cache';
        $cached = json_decode((string)Settings::get($key, ''), true);
        if (is_array($cached)
            && ($cached['session'] ?? '') === $sessionId
            && (time() - (int)($cached['at'] ?? 0)) < 60
            && is_array($cached['result'] ?? null)) {
            return $cached['result'];
        }
        // Short timeout on purpose: this is a health check, not a send.
        $result = self::deviceStatus($sessionId, 8);
        Settings::set($key, json_encode([
            'session' => $sessionId, 'at' => time(), 'result' => $result,
        ]), 'whatsapp');
        return $result;
    }

    /** An 8-character code, for linking on the same phone where no QR can be scanned. */
    public static function devicePair(string $sessionId, string $phone): array
    {
        return self::call('device_pair.php', ['session_id' => $sessionId, 'phone' => $phone], 'POST');
    }

    public static function deviceLogout(string $sessionId): array
    {
        return self::call('device_logout.php', ['session_id' => $sessionId], 'POST');
    }

    public static function deviceDelete(string $sessionId): array
    {
        return self::call('device_delete.php', ['session_id' => $sessionId], 'POST');
    }

    /** Tell the API where to POST this number's incoming messages. */
    public static function setWebhook(string $sessionId, string $url): array
    {
        return self::call('device_webhook.php', [
            'session_id' => $sessionId,
            'url' => $url,
            'enabled' => $url !== '',
        ], 'POST');
    }

    // ------------------------------------------------------------------------- messages

    /**
     * Send one message.
     *
     * `instant` asks the API to send it now and tell us what happened, rather than queueing
     * it — which is what this shop wants, because our own queue is already doing the
     * waiting and the pacing.
     */
    public static function send(string $to, string $text, ?string $mediaUrl = null, bool $instant = true): array
    {
        $payload = [
            'session_id' => self::sessionId(),
            'to' => $to,
            'instant' => $instant,
        ];
        if ($text !== '') {
            $payload['text'] = $text;
        }
        if ($mediaUrl) {
            $payload['media_url'] = $mediaUrl;
        }
        return self::call('send.php', $payload, 'POST');
    }

    public static function messageStatus(int $id): array
    {
        return self::call('message_status.php', ['id' => $id]);
    }

    /** The address the API should post replies to, for this installation. */
    public static function webhookUrl(): string
    {
        $secret = (string)Settings::get('wa_webhook_secret', '');
        if ($secret === '') {
            $secret = random_token(16);
            Settings::set('wa_webhook_secret', $secret, 'whatsapp');
        }
        return rtrim(base_url(), '/') . '/wa-hook/' . $secret;
    }
}

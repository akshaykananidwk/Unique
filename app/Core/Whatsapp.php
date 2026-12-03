<?php
declare(strict_types=1);

namespace App\Core;

class Whatsapp
{
    private static bool $autoFlushRegistered = false;

    public static function enabled(): bool
    {
        return Settings::getBool('wa_enabled', false);
    }

    /** Auto-send messages the moment they are queued, without waiting for the cron. */
    public static function autoSendEnabled(): bool
    {
        return self::enabled() && Settings::getBool('wa_auto_send', true);
    }

    /**
     * Register a once-per-request shutdown hook that flushes pending messages AFTER the
     * response is sent (via fastcgi_finish_request when available, so the user never waits).
     * This makes messages go out immediately even when no cron job is configured.
     * Call it early (before dispatch) in the front controllers.
     */
    public static function registerAutoFlush(): void
    {
        if (self::$autoFlushRegistered) {
            return;
        }
        self::$autoFlushRegistered = true;
        register_shutdown_function(static function (): void {
            if (!self::autoSendEnabled()) {
                return;
            }
            // Anything actually due to send right now?
            try {
                $due = (int)DB::val(
                    'SELECT COUNT(*) FROM `' . tbl('whatsapp_queue') . "` WHERE status = 'pending'
                     AND (scheduled_at IS NULL OR scheduled_at <= ?)",
                    [now()]
                );
            } catch (\Throwable) {
                return;
            }
            if ($due < 1) {
                return;
            }
            // Flush the HTTP response first so the user isn't kept waiting
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            // Guard against overlapping flushes (other requests / the cron worker)
            $lock = @fopen(BASE_PATH . '/storage/wa_autoflush.lock', 'c');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
                if ($lock) {
                    fclose($lock);
                }
                return;
            }
            try {
                self::processQueue(30);
            } catch (\Throwable $e) {
                Logger::file('whatsapp', 'auto-flush error: ' . $e->getMessage());
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        });
    }

    /** Render a template body by substituting {placeholders}. */
    public static function render(string $body, array $data): string
    {
        return preg_replace_callback(
            '/\{([a-z0-9_]+)\}/i',
            fn($m) => (string)($data[$m[1]] ?? $m[0]),
            $body
        ) ?? $body;
    }

    /**
     * Queue a message from a template for its configured recipient(s).
     * $ctx supplies routing info: customer_phone, designer_phone, branch_id, media_url.
     */
    /** @return array<int,int> the queue rows created, so a caller can send them at once */
    public static function queueTemplate(string $code, array $data, array $ctx = []): array
    {
        if (!self::enabled()) {
            return [];
        }
        $tpl = DB::get('SELECT * FROM `' . tbl('whatsapp_templates') . '` WHERE code = ? AND is_active = 1', [$code]);
        if (!$tpl) {
            return [];
        }
        $numbers = self::resolveRecipients($tpl, $ctx);
        if (!$numbers) {
            return [];
        }
        $message = self::render((string)$tpl['body'], $data);
        $delay = max(0, (int)$tpl['delay_minutes']);
        $scheduledAt = date('Y-m-d H:i:s', time() + $delay * 60);
        // Quiet hours apply only to non-urgent bulk messages. Transactional messages
        // (proof link, order confirmation, OTP, payment receipt, status updates) go immediately.
        if (self::isQuietHoursEligible((string)$tpl['event_key'])) {
            $scheduledAt = self::applyQuietHours($scheduledAt);
        }
        $ids = [];
        foreach (array_unique($numbers) as $number) {
            $id = self::queueRaw(
                $number,
                $message,
                $ctx['media_url'] ?? ($tpl['media_url'] ?: null),
                $code,
                (string)$tpl['event_key'],
                $ctx['ref_type'] ?? null,
                isset($ctx['ref_id']) ? (int)$ctx['ref_id'] : null,
                (int)($ctx['priority'] ?? 5),
                $scheduledAt
            );
            if ($id) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    public static function queueRaw(
        string $toNumber,
        string $message,
        ?string $mediaUrl = null,
        ?string $templateCode = null,
        ?string $eventKey = null,
        ?string $refType = null,
        ?int $refId = null,
        int $priority = 5,
        ?string $scheduledAt = null
    ): ?int {
        $normalized = normalize_phone($toNumber);
        if (!$normalized) {
            Logger::file('whatsapp', "Skipped queueing — invalid number '$toNumber' for template " . ($templateCode ?? '-'));
            return null;
        }
        return DB::insert('whatsapp_queue', [
            'template_code' => $templateCode,
            'event_key' => $eventKey,
            'to_number' => $normalized,
            'message' => $message,
            'media_url' => $mediaUrl,
            'ref_type' => $refType,
            'ref_id' => $refId,
            'priority' => $priority,
            'status' => 'pending',
            'max_attempts' => Settings::getInt('wa_max_attempts', 3),
            'scheduled_at' => $scheduledAt ?? now(),
            'created_at' => now(),
        ]);
    }

    /** Only non-urgent bulk reminders respect quiet hours; transactional messages send immediately. */
    private static function isQuietHoursEligible(string $eventKey): bool
    {
        $bulk = ['payment.balance_reminder', 'order.overdue', 'system.daily_summary', 'proof.reminder'];
        return in_array($eventKey, $bulk, true);
    }

    /** Push a send time out of the configured quiet window. */
    public static function applyQuietHours(string $datetime): string
    {
        $start = (string)Settings::get('wa_quiet_start', '');
        $end = (string)Settings::get('wa_quiet_end', '');
        if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end) || $start === $end) {
            return $datetime;
        }
        $ts = strtotime($datetime);
        $time = date('H:i', $ts);
        $inQuiet = $start < $end
            ? ($time >= $start && $time < $end)
            : ($time >= $start || $time < $end); // window crosses midnight
        if (!$inQuiet) {
            return $datetime;
        }
        $endToday = strtotime(date('Y-m-d ', $ts) . $end . ':00');
        if ($endToday <= $ts) {
            $endToday = strtotime('+1 day', $endToday);
        }
        return date('Y-m-d H:i:s', $endToday);
    }

    /** Direct API call. @return array{ok:bool,response:string} */
    public static function sendNow(string $number, string $message, ?string $mediaUrl = null): array
    {
        // The v1 API is a different shape entirely — key in a header, device in the body.
        // The queue, the templates and the pacing above this line do not change.
        if (WaApi::active()) {
            if (WaApi::sessionId() === '') {
                return ['ok' => false, 'response' => 'No WhatsApp number is linked yet. Settings → WhatsApp → Connect.'];
            }
            $r = WaApi::send($number, $message, $mediaUrl);

            // The shop phone drops off constantly — switched off, out of data, WhatsApp Web
            // logged out overnight — and `instant` means "deliver now or fail". The API
            // says so itself and names the remedy: "Send without instant to queue it."
            // Without this, a phone that is briefly away turns a customer's proof link
            // into a failed row that nobody reads. With it, the API holds the message and
            // delivers it when the phone comes back, which is what the shop wanted anyway.
            if (!$r['ok'] && $r['code'] === 'device_offline') {
                $queued = WaApi::send($number, $message, $mediaUrl, false);
                if ($queued['ok']) {
                    return [
                        'ok' => true,
                        'response' => 'the phone is offline, so WhatsApp is holding this and will '
                            . 'deliver it when the phone reconnects'
                            . (isset($queued['data']['ids'][0]) ? ' (#' . $queued['data']['ids'][0] . ')' : ''),
                    ];
                }
                // Report the second answer: the first one is now the less useful of the two.
                $r = $queued;
            }

            if ($r['ok']) {
                return [
                    'ok' => true,
                    'response' => 'sent via API v1'
                        . (isset($r['data']['ids'][0]) ? ' #' . $r['data']['ids'][0] : ''),
                ];
            }
            // On a failure, say everything we were told. A note like "error: refused" is
            // what left the shop with nothing to go on; the code, the HTTP status and the
            // server's own body are what actually identify the problem.
            $note = ($r['code'] !== '' ? $r['code'] . ': ' : '') . $r['error'];
            if ($r['http'] > 0) {
                $note .= ' (HTTP ' . $r['http'] . ')';
            }
            $raw = trim((string)($r['raw'] ?? ''));
            if ($raw !== '' && $raw !== $r['error']) {
                $note .= ' — ' . mb_substr($raw, 0, 1200);
            }
            return ['ok' => false, 'response' => $note];
        }

        $apiUrl = (string)Settings::get('wa_api_url', 'https://bulk.akdwk.in/api.php');
        $apiKey = (string)Settings::get('wa_api_key', '');
        $sessionId = (string)Settings::get('wa_session_id', '');
        if ($apiUrl === '' || $apiKey === '') {
            // The trap: a phone linked by QR fills in the v1 device and key, but if the
            // provider dropdown is still on "Old api.php" every message comes down here,
            // finds no key, and fails — while the Connect panel shows a linked number.
            // Say that, rather than reporting a missing key the shop never meant to use.
            if (WaApi::sessionId() !== '' || WaApi::key() !== '') {
                return ['ok' => false, 'response' =>
                    'Your number is linked through the Developer API v1, but Settings → WhatsApp '
                    . 'still has "Old api.php" selected, so nothing is sent through it. '
                    . 'Change API to "Developer API v1 (QR linking)" and save.'];
            }
            return ['ok' => false, 'response' =>
                'No WhatsApp API is set up yet. Settings → WhatsApp — either paste the master key '
                . 'and link a number by QR, or fill in the old api.php key.'];
        }
        $payload = [
            'api_key' => $apiKey,
            'number' => $number,
            'message' => $message,
            'session_id' => $sessionId,
        ];
        if ($mediaUrl) {
            $payload['media_url'] = $mediaUrl;
        }
        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0) {
            return ['ok' => false, 'response' => "cURL error: $error"];
        }
        $body = (string)$response;
        $ok = $httpCode >= 200 && $httpCode < 300;
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            $flag = $decoded['status'] ?? $decoded['success'] ?? null;
            if ($flag !== null) {
                $ok = $ok && !in_array(strtolower((string)$flag), ['false', 'error', 'failed', '0'], true);
            }
        }
        return ['ok' => $ok, 'response' => "HTTP $httpCode: " . substr($body, 0, 4000)];
    }

    /**
     * Send specific queued rows right now, and say what happened to each.
     *
     * The cron and the auto-flush are fine for the ordinary stream of messages, but when
     * somebody presses a button and watches for the message to land, "queued" is not an
     * answer — the only useful reply is whether it went, and if not, what the server said.
     *
     * @param  array<int,int> $ids
     * @return array{sent:int,failed:int,errors:array<int,string>}
     */
    public static function sendQueued(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));
        $result = ['sent' => 0, 'failed' => 0, 'errors' => []];
        if (!$ids || !self::enabled()) {
            return $result;
        }
        $place = implode(',', array_fill(0, count($ids), '?'));
        $rows = DB::all(
            'SELECT * FROM `' . tbl('whatsapp_queue') . "` WHERE id IN ($place) AND status = 'pending'",
            $ids
        );
        foreach ($rows as $row) {
            DB::run(
                'UPDATE `' . tbl('whatsapp_queue') . '` SET status = ?, attempts = attempts + 1 WHERE id = ?',
                ['processing', $row['id']]
            );
            $r = self::sendNow((string)$row['to_number'], (string)$row['message'], $row['media_url'] ?: null);
            if ($r['ok']) {
                DB::update('whatsapp_queue', [
                    'status' => 'sent', 'sent_at' => now(),
                    'api_response' => $r['response'], 'last_error' => null,
                ], ['id' => $row['id']]);
                $result['sent']++;
            } else {
                // Back to pending so the usual retries still apply — this was one attempt,
                // not the last word.
                DB::update('whatsapp_queue', [
                    'status' => 'pending', 'last_error' => $r['response'],
                    'api_response' => $r['response'],
                    'scheduled_at' => date('Y-m-d H:i:s', time() + 60),
                ], ['id' => $row['id']]);
                $result['failed']++;
                $result['errors'][] = $r['response'];
            }
        }
        return $result;
    }

    /** Process pending queue rows. Returns number sent. Used by the cron worker. */
    public static function processQueue(int $maxRows = 0): int
    {
        // Record every attempt to run — lets the UI detect whether the worker/cron is alive
        Settings::set('wa_last_worker_run', now(), 'whatsapp');
        if (!self::enabled()) {
            return 0;
        }
        $ratePerMin = max(1, Settings::getInt('wa_rate_limit_per_min', 12));
        $maxRows = $maxRows > 0 ? $maxRows : $ratePerMin;
        $delayMicro = (int)(60 / $ratePerMin * 1_000_000);
        $backoffMinutes = [1, 5, 30];
        $sent = 0;

        $rows = DB::all(
            'SELECT * FROM `' . tbl('whatsapp_queue') . '`
             WHERE status = ? AND (scheduled_at IS NULL OR scheduled_at <= ?)
             ORDER BY priority ASC, scheduled_at ASC, id ASC LIMIT ' . (int)$maxRows,
            ['pending', now()]
        );
        foreach ($rows as $row) {
            // Claim the row; another worker may have taken it
            $claimed = DB::run(
                'UPDATE `' . tbl('whatsapp_queue') . '` SET status = ?, attempts = attempts + 1 WHERE id = ? AND status = ?',
                ['processing', $row['id'], 'pending']
            )->rowCount();
            if (!$claimed) {
                continue;
            }
            $result = self::sendNow((string)$row['to_number'], (string)$row['message'], $row['media_url'] ?: null);
            if ($result['ok']) {
                DB::update('whatsapp_queue', [
                    'status' => 'sent',
                    'sent_at' => now(),
                    'api_response' => $result['response'],
                    'last_error' => null,
                ], ['id' => $row['id']]);
                $sent++;
            } else {
                $attempts = (int)$row['attempts'] + 1;
                $maxAttempts = (int)$row['max_attempts'];
                if ($attempts >= $maxAttempts) {
                    DB::update('whatsapp_queue', [
                        'status' => 'failed',
                        'last_error' => $result['response'],
                        'api_response' => $result['response'],
                    ], ['id' => $row['id']]);
                } else {
                    $backoff = $backoffMinutes[min($attempts - 1, count($backoffMinutes) - 1)];
                    DB::update('whatsapp_queue', [
                        'status' => 'pending',
                        'last_error' => $result['response'],
                        'scheduled_at' => date('Y-m-d H:i:s', time() + $backoff * 60),
                    ], ['id' => $row['id']]);
                }
            }
            usleep($delayMicro);
        }
        if ($sent > 0) {
            Settings::set('wa_last_worker_sent_at', now(), 'whatsapp');
        }
        return $sent;
    }

    /**
     * Health check for the WhatsApp pipeline — powers the Settings diagnostics panel
     * and answers "are my settings correct / why aren't messages going?".
     * @return array{ok:bool,checks:array<int,array{label:string,ok:bool,level:string,detail:string}>,counts:array}
     */
    public static function diagnostics(): array
    {
        $checks = [];
        $add = function (string $label, bool $ok, string $detail = '', string $level = 'danger') use (&$checks): void {
            $checks[] = ['label' => $label, 'ok' => $ok, 'level' => $ok ? 'success' : $level, 'detail' => $detail];
        };

        $enabled = self::enabled();
        $add('Master switch is ON', $enabled,
            $enabled ? 'WhatsApp sending is enabled.' : 'Turn on "Enable WhatsApp sending" above — nothing is queued or sent while it is off.');

        // The two APIs need different things set, so check whichever one is in use —
        // telling a v1 shop to fill in the old api.php key would be no help at all.
        if (WaApi::active() || (string)Settings::get('wa_provider', 'legacy') === 'v1') {
            $master = WaApi::key();
            $add('Master key is saved', $master !== '',
                $master !== '' ? 'Saved (encrypted).' : 'Paste the mk_… master key above and save.');

            // Ask the API, not the settings table. A saved device id only proves somebody
            // once pressed Connect; it says nothing about whether that device still
            // exists. Delete it in the provider's panel, or let it lapse, and this check
            // went on reporting a linked number while every send came back
            // "No device with this session_id on your account" — a green tick directly
            // above the Connect panel saying the opposite.
            $session = WaApi::sessionId();
            if ($session === '') {
                $add('A WhatsApp number is linked', false,
                    'Press "Connect / show QR" above and scan with the shop phone.');
            } else {
                $state = WaApi::deviceStatusCached($session);
                if (!$state['ok']) {
                    $add('A WhatsApp number is linked', false,
                        'The saved device (' . $session . ') is not working: ' . $state['error']
                        . ' Press "Connect / show QR" above and scan again.');
                } else {
                    $connected = (string)($state['data']['status'] ?? $state['data']['state'] ?? '');
                    $isUp = in_array(strtolower($connected), ['connected', 'online', 'ready', 'authenticated'], true);
                    $add('A WhatsApp number is linked', $isUp,
                        $isUp
                            ? 'Connected. Device ' . $session
                            : 'The phone is not connected right now'
                              . ($connected !== '' ? ' (' . $connected . ')' : '')
                              . '. Messages will be held by WhatsApp and delivered when it comes back, '
                              . 'but open WhatsApp on the shop phone to be sure.',
                        'warning');
                }
            }

            if ($session !== '') {
                $hooked = (string)Settings::get('wa_webhook_registered', '0') === '1';
                $add('Replies come back to this site', $hooked,
                    $hooked ? WaApi::webhookUrl() : 'Press "Reply address" above. The site must be reachable from the internet.',
                    'warning');
            }
        } else {
            // The commonest way to end up sending nothing at all: link a phone by QR,
            // which fills in the v1 device and key, but leave the provider dropdown on
            // "Old api.php". Every message then goes down the old path, finds no key
            // there, fails, and retries for ever — while the Connect panel shows a
            // happily linked number.
            if (WaApi::sessionId() !== '' || WaApi::key() !== '') {
                $add('The wrong API is selected', false,
                    'A number is linked through the Developer API v1, but "Old api.php" is '
                    . 'selected above, so nothing is being sent through it. Change API to '
                    . '"Developer API v1 (QR linking)" and save.');
            }

            $apiUrl = (string)Settings::get('wa_api_url', '');
            $add('API URL is set', $apiUrl !== '', $apiUrl !== '' ? $apiUrl : 'Enter the API URL (default https://bulk.akdwk.in/api.php).');

            $key = (string)Settings::get('wa_api_key', '');
            $add('API key is saved', $key !== '', $key !== '' ? 'Saved (encrypted).' : 'Enter and save the API key.');

            $session = (string)Settings::get('wa_session_id', '');
            $add('Session ID / device is set', $session !== '',
                $session !== '' ? '' : 'Some accounts need the session/device id — set it if your provider requires it.', 'warning');
        }

        // The label has to state what is actually true. A fixed "Auto-send is ON" next to
        // a tick that says it is off is the screen arguing with itself, and the reader
        // believes whichever half they happened to read.
        $autoSend = self::autoSendEnabled();
        $add($autoSend ? 'Auto-send is ON — no cron needed' : 'Auto-send is OFF', $autoSend,
            $autoSend
                ? 'Messages are sent immediately, right after each action — you never need to press "Send pending now".'
                : 'Messages wait for the cron worker instead of going straight out. Turn on "Send messages immediately" above, or make sure the per-minute cron is running.',
            'warning');

        // Queue health
        $counts = [];
        foreach (['pending', 'processing', 'sent', 'failed'] as $st) {
            $counts[$st] = (int)DB::val('SELECT COUNT(*) FROM `' . tbl('whatsapp_queue') . '` WHERE status = ?', [$st]);
        }
        $counts['total'] = array_sum($counts);

        // Worker / cron alive? (only relevant as a backstop — auto-send covers the common case)
        $lastRun = (string)Settings::get('wa_last_worker_run', '');
        $lastRunTs = $lastRun ? strtotime($lastRun) : 0;
        $recent = $lastRunTs && (time() - $lastRunTs) < 600; // within 10 minutes
        if (!$autoSend) {
            $add('Sending worker (cron) is running', $recent,
                $lastRun
                    ? ('Last run: ' . fmt_date($lastRun, true) . ($recent ? '' : ' — more than 10 minutes ago. Either turn on Auto-send above, or check Admin → Cron Jobs.'))
                    : 'The worker has never run. Turn on Auto-send above (recommended), or add the master cron — see Admin → Cron Jobs.',
                'warning');
            if ($counts['pending'] > 0 && !$recent) {
                $add($counts['pending'] . ' message(s) waiting in the queue', false,
                    'Turn on Auto-send, or press "Send pending now" to send them immediately.', 'warning');
            }
        }

        // Any error at all, not only on a row that has given up. A message that failed
        // twice is put back to 'pending' with its error recorded and a retry time set —
        // which is exactly the state a shop is in while it is saying "nothing is going
        // out". Looking only at 'failed' rows showed such a shop no error whatsoever.
        // A switched-off template queues nothing at all, silently — no row, no error, no
        // trace. The shop then sees an empty queue and a page saying everything is fine,
        // while the customer never hears from them.
        $offTemplates = DB::all(
            'SELECT code FROM `' . tbl('whatsapp_templates') . '` WHERE is_active = 0 ORDER BY code'
        );
        if ($offTemplates) {
            $names = array_column($offTemplates, 'code');
            $add(count($names) . ' message type(s) are switched off', false,
                'Nothing is queued for: ' . implode(', ', array_slice($names, 0, 8))
                . (count($names) > 8 ? ' and ' . (count($names) - 8) . ' more' : '')
                . '. Turn them back on under WhatsApp → Templates.',
                'warning');
        }

        $lastError = DB::get(
            'SELECT to_number, status, attempts, last_error, scheduled_at FROM `' . tbl('whatsapp_queue') . '`
              WHERE last_error IS NOT NULL AND last_error <> \'\' ORDER BY id DESC LIMIT 1'
        );
        if ($lastError) {
            $when = (string)$lastError['status'] === 'pending' && $lastError['scheduled_at']
                ? ' Retrying at ' . fmt_date($lastError['scheduled_at'], true) . '.'
                : '';
            $add('Last thing the API said', false,
                'To ' . $lastError['to_number'] . ' (attempt ' . (int)$lastError['attempts'] . '): '
                . mb_substr((string)$lastError['last_error'], 0, 400) . $when,
                'warning');
        }

        // Messages piling up while auto-send is on means the sending itself is failing,
        // not that nobody has pressed a button. This is the complaint itself — "messages
        // are not going" — so it counts against the badge rather than sitting as a note
        // under a green "Ready to send".
        if ($autoSend && $counts['pending'] > 0 && $lastError) {
            $add($counts['pending'] . ' message(s) are not going out', false,
                'Auto-send is on, so these are not waiting their turn — the API is refusing them. '
                . 'The reason is on the line above.');
        }
        if ($counts['failed'] > 0) {
            $add($counts['failed'] . ' message(s) gave up after retrying', false,
                'Fix the cause, then press "Retry failed" on the logs page to send them.', 'warning');
        }

        // The last test send is the most direct evidence there is: it was sent by hand,
        // just now, straight at the API. If that came back refused, nothing on this page
        // should be claiming the shop is ready to send.
        $test = json_decode((string)Settings::get('wa_last_test', ''), true);
        if (is_array($test) && isset($test['ok'])) {
            $when = isset($test['at']) ? ' (' . fmt_date((string)$test['at'], true) . ')' : '';
            $add('Last test send' . $when, (bool)$test['ok'],
                (bool)$test['ok']
                    ? 'Accepted by the server, to ' . (string)($test['to'] ?? '') . '.'
                    : mb_substr((string)($test['response'] ?? 'Refused.'), 0, 400));
        }

        // "Ready to send" has to mean every check that matters actually passed. It used to
        // be worked out from two variables that only exist on the old api.php path, so a
        // v1 shop with no number linked was told it was ready while the list underneath
        // said the opposite — and nobody could see why messages were not going.
        $ok = true;
        foreach ($checks as $c) {
            if (!$c['ok'] && $c['level'] === 'danger') {
                $ok = false;
                break;
            }
        }
        return ['ok' => $ok, 'checks' => $checks, 'counts' => $counts];
    }

    private static function resolveRecipients(array $tpl, array $ctx): array
    {
        $numbers = [];
        switch ($tpl['recipient']) {
            case 'customer':
                if (!empty($ctx['customer_phone'])) {
                    $numbers[] = (string)$ctx['customer_phone'];
                }
                break;
            case 'designer':
                if (!empty($ctx['designer_phone'])) {
                    $numbers[] = (string)$ctx['designer_phone'];
                }
                break;
            case 'production':
                $numbers = self::roleNumbers('production', $ctx['branch_id'] ?? null);
                break;
            case 'branch_manager':
                $numbers = self::roleNumbers('branch_manager', $ctx['branch_id'] ?? null);
                break;
            case 'admin':
                $numbers = self::roleNumbers('super_admin', null);
                break;
            case 'custom':
                foreach (preg_split('/[,\s]+/', (string)$tpl['custom_numbers']) ?: [] as $n) {
                    if (trim($n) !== '') {
                        $numbers[] = trim($n);
                    }
                }
                break;
        }
        return $numbers;
    }

    private static function roleNumbers(string $roleSlug, ?int $branchId): array
    {
        $sql = 'SELECT u.phone FROM `' . tbl('users') . '` u
                JOIN `' . tbl('roles') . '` r ON r.id = u.role_id
                WHERE r.slug = ? AND u.is_active = 1 AND u.deleted_at IS NULL';
        $params = [$roleSlug];
        if ($branchId) {
            $sql .= ' AND (u.primary_branch_id = ? OR EXISTS (
                        SELECT 1 FROM `' . tbl('user_branches') . '` ub
                        WHERE ub.user_id = u.id AND ub.branch_id = ?))';
            $params[] = $branchId;
            $params[] = $branchId;
        }
        return array_column(DB::all($sql, $params), 'phone');
    }
}

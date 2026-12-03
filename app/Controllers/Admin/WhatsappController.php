<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Acl;
use App\Core\DB;
use App\Core\Logger;
use App\Core\Settings;
use App\Core\WaApi;
use App\Core\Whatsapp;

class WhatsappController extends Controller
{
    public function settings(): void
    {
        Acl::require('whatsapp.settings');
        $settings = [
            'wa_enabled' => Settings::getBool('wa_enabled') ? '1' : '0',
            'wa_auto_send' => Settings::getBool('wa_auto_send', true) ? '1' : '0',
            'wa_api_url' => (string)Settings::get('wa_api_url', 'https://bulk.akdwk.in/api.php'),
            'wa_api_key' => (string)Settings::get('wa_api_key', ''),
            'wa_session_id' => (string)Settings::get('wa_session_id', ''),
            'wa_device_id' => (string)Settings::get('wa_device_id', ''),
            'wa_country_code' => (string)Settings::get('wa_country_code', '91'),
            'wa_rate_limit_per_min' => (string)Settings::getInt('wa_rate_limit_per_min', 12),
            'wa_max_attempts' => (string)Settings::getInt('wa_max_attempts', 3),
            'wa_quiet_start' => (string)Settings::get('wa_quiet_start', ''),
            'wa_quiet_end' => (string)Settings::get('wa_quiet_end', ''),
            'wa_webhook_secret' => (string)Settings::get('wa_webhook_secret', ''),
            'wa_provider' => (string)Settings::get('wa_provider', 'legacy'),
            'wa_api_base' => (string)Settings::get('wa_api_base', WaApi::DEFAULT_BASE),
            'wa_master_key' => (string)Settings::get('wa_master_key', ''),
            'wa_webhook_registered' => (string)Settings::get('wa_webhook_registered', '0'),
        ];
        $diagnostics = Whatsapp::diagnostics();
        // What the last test send actually got back, kept so it is still there after a
        // setting is changed and the page reloads.
        $lastTest = json_decode((string)Settings::get('wa_last_test', ''), true);
        $lastTest = is_array($lastTest) ? $lastTest : null;
        $this->render('whatsapp/settings', compact('settings', 'diagnostics', 'lastTest'));
    }

    /** Manually flush the queue from the browser (fallback when cron isn't set up, and for testing). */
    public function processNow(): void
    {
        Acl::require('whatsapp.settings');
        if (!Whatsapp::enabled()) {
            flash('danger', 'Turn on the master switch first — WhatsApp sending is disabled.');
            redirect(admin_url('whatsapp/settings'));
        }
        // A manual flush should try everything pending now, ignoring retry backoff windows
        DB::run('UPDATE `' . tbl('whatsapp_queue') . "` SET scheduled_at = NOW() WHERE status = 'pending' AND scheduled_at > NOW()");
        $before = (int)DB::val('SELECT COUNT(*) FROM `' . tbl('whatsapp_queue') . "` WHERE status = 'pending'");
        set_time_limit(120);
        // Send a decent batch regardless of the per-minute rate limit for a manual flush
        $sent = Whatsapp::processQueue(50);
        $pending = (int)DB::val('SELECT COUNT(*) FROM `' . tbl('whatsapp_queue') . "` WHERE status = 'pending'");
        $failed = (int)DB::val('SELECT COUNT(*) FROM `' . tbl('whatsapp_queue') . "` WHERE status = 'failed'");
        // The exact API error from the most recent attempt in this run
        $lastError = DB::val('SELECT last_error FROM `' . tbl('whatsapp_queue') . "` WHERE last_error IS NOT NULL ORDER BY id DESC LIMIT 1");
        Logger::activity('whatsapp', 'process_now', null, null, "Manual queue flush — sent $sent of $before");

        if ($sent > 0) {
            flash('success', "Sent $sent message(s)." . ($pending ? " $pending still waiting." : '') . ($failed ? " $failed failed — see the logs." : ''));
        } elseif ($before === 0) {
            flash('info', 'No pending messages were due to send right now.');
        } else {
            // Attempted but none succeeded — show the real reason (usually a wrong API key)
            $hint = $lastError ? ' The API said: <code>' . e(mb_substr((string)$lastError, 0, 200)) . '</code>' : '';
            flash('danger', "Tried to send $before message(s) but none went through — check the API key / session in the settings above." . $hint);
        }
        redirect(admin_url('whatsapp/settings'));
    }

    public function saveSettings(): void
    {
        Acl::require('whatsapp.settings');
        Settings::set('wa_enabled', !empty($_POST['wa_enabled']) ? '1' : '0', 'whatsapp');
        Settings::set('wa_auto_send', !empty($_POST['wa_auto_send']) ? '1' : '0', 'whatsapp');
        Settings::set('wa_api_url', trim((string)($_POST['wa_api_url'] ?? '')), 'whatsapp');
        // Masked key field: only overwrite when the admin typed a new value
        $key = trim((string)($_POST['wa_api_key'] ?? ''));
        if ($key !== '' && !preg_match('/^\*+$/', $key)) {
            Settings::set('wa_api_key', $key, 'whatsapp', true);
        }
        Settings::set('wa_session_id', trim((string)($_POST['wa_session_id'] ?? '')), 'whatsapp');
        Settings::set('wa_country_code', preg_replace('/\D/', '', (string)($_POST['wa_country_code'] ?? '91')) ?: '91', 'whatsapp');
        Settings::set('wa_rate_limit_per_min', (string)max(1, min(60, (int)($_POST['wa_rate_limit_per_min'] ?? 12))), 'whatsapp');
        Settings::set('wa_max_attempts', (string)max(1, min(10, (int)($_POST['wa_max_attempts'] ?? 3))), 'whatsapp');
        foreach (['wa_quiet_start', 'wa_quiet_end'] as $field) {
            $v = trim((string)($_POST[$field] ?? ''));
            Settings::set($field, preg_match('/^\d{2}:\d{2}$/', $v) ? $v : '', 'whatsapp');
        }
        if (!empty($_POST['regenerate_secret'])) {
            Settings::set('wa_webhook_secret', random_token(16), 'whatsapp');
        }
        // v1 API: a master key in a header and a device you link with a QR. The old
        // api.php settings above stay put, so switching back is one dropdown.
        Settings::set('wa_provider', ($_POST['wa_provider'] ?? '') === 'v1' ? 'v1' : 'legacy', 'whatsapp');
        Settings::set('wa_api_base', trim((string)($_POST['wa_api_base'] ?? '')) ?: WaApi::DEFAULT_BASE, 'whatsapp');
        $master = trim((string)($_POST['wa_master_key'] ?? ''));
        if ($master !== '' && !str_starts_with($master, '••')) {
            Settings::set('wa_master_key', $master, 'whatsapp', true);
        }
        Logger::activity('whatsapp', 'settings', null, null, 'WhatsApp settings updated');
        flash('success', 'WhatsApp settings saved.');
        redirect(admin_url('whatsapp/settings'));
    }

    // ------------------------------------------------------------------ linking a number
    // The page never sees the master key: it calls these, and these call the API.

    /** JSON for the page's own fetch() calls. */
    private function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Make a device slot and remember it as the number this shop sends from. */
    public function deviceCreate(): void
    {
        Acl::require('whatsapp.settings');
        $r = WaApi::deviceCreate();
        if (!$r['ok']) {
            $this->json(['ok' => false, 'message' => $r['error']]);
        }
        $sid = (string)($r['data']['device']['session_id'] ?? '');
        if ($sid === '') {
            $this->json(['ok' => false, 'message' => 'The API did not return a device id.']);
        }
        Settings::set('wa_device_id', $sid, 'whatsapp');
        WaApi::forgetDeviceState();
        Settings::set('wa_webhook_registered', '0', 'whatsapp');
        Logger::activity('whatsapp', 'device_create', null, null, 'WhatsApp device created: ' . $sid);
        $this->json(['ok' => true, 'session_id' => $sid]);
    }

    /**
     * The QR, polled from the page every few seconds.
     *
     * The moment the phone finishes scanning, the webhook is registered — otherwise
     * replies would arrive nowhere and somebody would have to remember this step.
     */
    public function deviceQr(): void
    {
        Acl::require('whatsapp.settings');
        $sid = trim((string)($_GET['session_id'] ?? '')) ?: WaApi::sessionId();
        if ($sid === '') {
            $this->json(['ok' => false, 'message' => 'No device yet — press Connect first.']);
        }
        $r = WaApi::deviceQr($sid);
        if (!$r['ok']) {
            $this->json(['ok' => false, 'message' => $r['error'], 'code' => $r['code']]);
        }
        $state = (string)($r['data']['state'] ?? '');
        $out = [
            'ok' => true,
            'state' => $state,
            'qr' => (string)($r['data']['qr'] ?? ''),
            'number' => (string)($r['data']['number'] ?? ''),
        ];
        if ($state === 'connected') {
            $out['webhook'] = $this->registerWebhook($sid);
            $out['number'] = $out['number'] ?: $this->linkedNumber($sid);
        }
        $this->json($out);
    }

    public function deviceStatus(): void
    {
        Acl::require('whatsapp.settings');
        $sid = WaApi::sessionId();
        if ($sid === '') {
            $this->json(['ok' => true, 'state' => 'none']);
        }
        $r = WaApi::deviceStatus($sid);
        if (!$r['ok']) {
            $this->json(['ok' => false, 'message' => $r['error']]);
        }
        $d = $r['data']['device'] ?? [];
        $this->json([
            'ok' => true,
            'state' => (string)($d['state'] ?? 'unknown'),
            'status' => (string)($d['status'] ?? ''),
            'number' => (string)($d['number'] ?? ''),
        ]);
    }

    public function deviceLogout(): void
    {
        Acl::require('whatsapp.settings');
        $r = WaApi::deviceLogout(WaApi::sessionId());
        Logger::activity('whatsapp', 'device_logout', null, null, 'WhatsApp number logged out');
        flash($r['ok'] ? 'success' : 'danger',
            $r['ok'] ? 'Logged out. Scan again to link a number.' : e($r['error']));
        redirect(admin_url('whatsapp/settings'));
    }

    public function deviceDelete(): void
    {
        Acl::require('whatsapp.settings');
        $sid = WaApi::sessionId();
        $r = WaApi::deviceDelete($sid);
        if ($r['ok']) {
            Settings::set('wa_device_id', '', 'whatsapp');
            WaApi::forgetDeviceState();
            Settings::set('wa_webhook_registered', '0', 'whatsapp');
        }
        Logger::activity('whatsapp', 'device_delete', null, null, 'WhatsApp device removed: ' . $sid);
        flash($r['ok'] ? 'success' : 'danger',
            $r['ok'] ? 'Device removed. The slot is free again.' : e($r['error']));
        redirect(admin_url('whatsapp/settings'));
    }

    /** Point the API at this installation, by hand from the settings page. */
    public function deviceWebhook(): void
    {
        Acl::require('whatsapp.settings');
        $sid = WaApi::sessionId();
        if ($sid === '') {
            flash('warning', 'No number is linked yet — press "Connect / show QR" and scan first.');
            redirect(admin_url('whatsapp/settings'));
        }
        $r = WaApi::setWebhook($sid, WaApi::webhookUrl());
        Settings::set('wa_webhook_registered', $r['ok'] ? '1' : '0', 'whatsapp');
        // Pass on what the API said rather than guessing at the cause.
        flash($r['ok'] ? 'success' : 'danger', $r['ok']
            ? 'Replies will now come to this website: ' . e(WaApi::webhookUrl())
            : 'The WhatsApp server would not take the reply address — ' . e($r['error']));
        redirect(admin_url('whatsapp/settings'));
    }

    /** Tell the API where replies go. Done once; `force` does it again. */
    private function registerWebhook(string $sessionId, bool $force = false): bool
    {
        if ($sessionId === '') {
            return false;
        }
        if (!$force && Settings::get('wa_webhook_registered', '0') === '1') {
            return true;
        }
        $r = WaApi::setWebhook($sessionId, WaApi::webhookUrl());
        Settings::set('wa_webhook_registered', $r['ok'] ? '1' : '0', 'whatsapp');
        return $r['ok'];
    }

    private function linkedNumber(string $sessionId): string
    {
        $r = WaApi::deviceStatus($sessionId);
        return $r['ok'] ? (string)($r['data']['device']['number'] ?? '') : '';
    }

    public function testSend(): void
    {
        Acl::require('whatsapp.settings');
        $number = normalize_phone((string)($_POST['test_number'] ?? ''));
        if (!$number) {
            flash('danger', 'Enter a valid mobile number for the test.');
            redirect(admin_url('whatsapp/settings'));
        }
        $result = Whatsapp::sendNow($number, 'Test message from ' . Settings::get('business_name', 'Krishna Print') . ' — ' . now());
        Logger::activity('whatsapp', 'test_send', null, null, 'Test send to ' . $number . ' — ' . ($result['ok'] ? 'OK' : 'FAILED'));

        // Keep the answer. A flash is gone on the next click, and the whole point of a test
        // is to have something to read while you change a setting and try again — often
        // with somebody on the phone telling you what to look for.
        Settings::set('wa_last_test', json_encode([
            'at' => now(),
            'to' => $number,
            'ok' => $result['ok'],
            'response' => mb_substr((string)$result['response'], 0, 2000),
        ], JSON_UNESCAPED_UNICODE), 'whatsapp');

        flash($result['ok'] ? 'success' : 'danger',
            $result['ok']
                ? 'Test message sent to ' . e($number) . '. If it does not arrive on the phone, the API accepted it but WhatsApp did not deliver it — check that the linked number is still connected.'
                : 'Test failed. The reason is below, under Test Send.');
        redirect(admin_url('whatsapp/settings'));
    }

    public function templates(): void
    {
        Acl::require('whatsapp.templates');
        $templates = DB::all('SELECT * FROM `' . tbl('whatsapp_templates') . '` ORDER BY code');
        $this->render('whatsapp/templates', compact('templates'));
    }

    public function saveTemplate(string $id): void
    {
        Acl::require('whatsapp.templates');
        $template = DB::get('SELECT * FROM `' . tbl('whatsapp_templates') . '` WHERE id = ?', [(int)$id]);
        if (!$template) {
            abort(404, 'Template not found.');
        }
        DB::update('whatsapp_templates', [
            'title' => trim((string)($_POST['title'] ?? $template['title'])),
            'body' => (string)($_POST['body'] ?? $template['body']),
            'media_url' => trim((string)($_POST['media_url'] ?? '')) ?: null,
            'custom_numbers' => trim((string)($_POST['custom_numbers'] ?? '')) ?: null,
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            'delay_minutes' => max(0, (int)($_POST['delay_minutes'] ?? 0)),
            'updated_at' => now(),
        ], ['id' => (int)$id]);
        Logger::activity('whatsapp', 'template', 'whatsapp_template', (int)$id, 'Template ' . $template['code'] . ' updated');
        flash('success', 'Template saved.');
        redirect(admin_url('whatsapp/templates'));
    }

    public function logs(): void
    {
        Acl::require('whatsapp.logs');
        $where = ['1=1'];
        $params = [];
        if (!empty($_GET['status'])) {
            $where[] = 'q.status = ?';
            $params[] = $_GET['status'];
        }
        $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(q.to_number LIKE ? OR q.template_code LIKE ? OR q.message LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 30;
        $whereSql = implode(' AND ', $where);
        $total = (int)DB::val('SELECT COUNT(*) FROM `' . tbl('whatsapp_queue') . "` q WHERE $whereSql", $params);
        $rows = DB::all(
            'SELECT q.* FROM `' . tbl('whatsapp_queue') . "` q WHERE $whereSql
             ORDER BY q.id DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage),
            $params
        );
        $this->render('whatsapp/logs', compact('rows', 'total', 'page', 'perPage', 'q'));
    }

    public function resend(string $id): void
    {
        Acl::require('whatsapp.resend');
        $row = DB::get('SELECT * FROM `' . tbl('whatsapp_queue') . '` WHERE id = ?', [(int)$id]);
        if (!$row) {
            abort(404, 'Queue row not found.');
        }
        DB::update('whatsapp_queue', [
            'status' => 'pending',
            'attempts' => 0,
            'last_error' => null,
            'scheduled_at' => now(),
        ], ['id' => (int)$id]);
        Logger::activity('whatsapp', 'resend', 'whatsapp_queue', (int)$id, 'Message re-queued to ' . $row['to_number']);
        flash('success', 'Message re-queued — the worker sends it within a minute.');
        redirect(admin_url('whatsapp/logs'));
    }

    /**
     * Throw away one message from the queue.
     *
     * A failed row is not just clutter: every one of them keeps the status panel amber and
     * sits in "Retry failed", so a batch that failed for a reason long since fixed hides
     * whatever failed this morning. Once a message is stale — a proof link for a job that
     * went out last week — the honest thing is to be able to drop it.
     */
    public function deleteMessage(string $id): void
    {
        Acl::require('whatsapp.resend');
        $row = DB::get('SELECT to_number, status FROM `' . tbl('whatsapp_queue') . '` WHERE id = ?', [(int)$id]);
        if (!$row) {
            flash('danger', 'That message is no longer in the queue.');
            redirect(admin_url('whatsapp/logs'));
        }
        DB::run('DELETE FROM `' . tbl('whatsapp_queue') . '` WHERE id = ?', [(int)$id]);
        Logger::activity('whatsapp', 'delete', null, (int)$id,
            'Deleted a ' . $row['status'] . ' message to ' . $row['to_number']);
        flash('success', 'Message deleted.');
        $this->backToLogs();
    }

    /**
     * Clear out messages in bulk — by default the ones that gave up.
     *
     * Deliberately not offered for anything still pending: those have not been tried yet
     * and deleting one would quietly lose a message somebody is expecting.
     */
    public function deleteMessages(): void
    {
        Acl::require('whatsapp.resend');
        $status = (string)($_POST['status'] ?? 'failed');
        if (!in_array($status, ['failed', 'sent', 'cancelled'], true)) {
            flash('danger', 'Only failed, sent or cancelled messages can be cleared in bulk.');
            redirect(admin_url('whatsapp/logs'));
        }
        $count = DB::run(
            'DELETE FROM `' . tbl('whatsapp_queue') . '` WHERE status = ?',
            [$status]
        )->rowCount();
        Logger::activity('whatsapp', 'delete_bulk', null, null, "Deleted $count $status message(s)");
        flash('success', $count > 0
            ? "Deleted $count $status message(s)."
            : "There were no $status messages to delete.");
        $this->backToLogs();
    }

    /** Back to the logs page the user was looking at, filters and all. */
    private function backToLogs(): void
    {
        redirect(safe_back($_POST['back'] ?? '', admin_url('whatsapp/logs')));
    }

    public function resendFailed(): void
    {
        Acl::require('whatsapp.resend');
        $count = DB::run(
            'UPDATE `' . tbl('whatsapp_queue') . '` SET status = ?, attempts = 0, last_error = NULL, scheduled_at = ? WHERE status = ?',
            ['pending', now(), 'failed']
        )->rowCount();
        Logger::activity('whatsapp', 'resend_bulk', null, null, "Re-queued $count failed messages");
        flash('success', "Re-queued $count failed message(s).");
        redirect(admin_url('whatsapp/logs'));
    }

    public function inbound(): void
    {
        Acl::require('whatsapp.logs');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 30;
        $total = (int)DB::val('SELECT COUNT(*) FROM `' . tbl('whatsapp_inbound') . '`');
        $rows = DB::all(
            'SELECT wi.*, c.name AS customer_name, o.job_no
             FROM `' . tbl('whatsapp_inbound') . '` wi
             LEFT JOIN `' . tbl('customers') . '` c ON c.id = wi.matched_customer_id
             LEFT JOIN `' . tbl('orders') . "` o ON o.id = wi.matched_order_id
             ORDER BY wi.id DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage)
        );
        DB::run('UPDATE `' . tbl('whatsapp_inbound') . '` SET is_read = 1 WHERE is_read = 0');
        $this->render('whatsapp/inbound', compact('rows', 'total', 'page', 'perPage'));
    }
}

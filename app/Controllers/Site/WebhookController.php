<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Core\DB;
use App\Core\Logger;
use App\Core\Settings;

/**
 * Where the WhatsApp API posts what people send us.
 *
 * The inbound table has been here all along with nothing writing to it — there was no
 * address for the API to post to. This is that address: /wa-hook/<secret>, the secret
 * being the one on the WhatsApp settings page, so a stranger cannot push messages in.
 *
 * It answers 200 and gets out of the way. Anything slow belongs in the queue, not here:
 * a webhook that takes its time gets retried and then dropped.
 */
class WebhookController
{
    public function whatsapp(string $secret): void
    {
        $expected = (string)Settings::get('wa_webhook_secret', '');
        // hash_equals so a wrong secret cannot be found one character at a time.
        if ($expected === '' || !hash_equals($expected, $secret)) {
            http_response_code(404);
            exit;
        }

        $raw = (string)file_get_contents('php://input');
        $event = json_decode($raw, true);
        if (!is_array($event)) {
            $this->ok('ignored');
        }

        // Only what people send us. Our own outgoing messages come back as events too,
        // and writing those to the inbox would double every conversation.
        if (($event['event'] ?? '') !== 'incoming_message') {
            $this->ok('skipped');
        }

        $from = preg_replace('/\D/', '', (string)($event['sender'] ?? '')) ?? '';
        if ($from === '') {
            $this->ok('no sender');
        }
        $text = trim((string)($event['message'] ?? ''));

        [$customerId, $orderId] = $this->matchSender($from, $text);

        DB::insert('whatsapp_inbound', [
            'from_number' => mb_substr($from, 0, 20),
            'message' => $text,
            'raw_json' => mb_substr($raw, 0, 60000),
            'matched_customer_id' => $customerId,
            'matched_order_id' => $orderId,
            'is_read' => 0,
            'created_at' => now(),
        ]);

        // "STOP" means stop. Honouring it here keeps the shop out of trouble, and the
        // sending API skips the number as well.
        if (preg_match('/^\s*(stop|unsubscribe|band karo|બંધ)\s*$/iu', $text)) {
            Logger::file('whatsapp', "Opt-out received from $from");
        }

        $this->ok('stored');
    }

    /**
     * Work out who wrote in.
     *
     * The number finds the customer; a job number anywhere in the message finds the order.
     * Both are best-effort — an unmatched message is still worth keeping.
     *
     * @return array{0:?int,1:?int}
     */
    private function matchSender(string $from, string $text): array
    {
        $local = local_phone($from);
        $customerId = null;
        if ($local) {
            $customerId = DB::val(
                'SELECT customer_id FROM `' . tbl('customer_contacts') . '`
                 WHERE phone = ? AND deleted_at IS NULL LIMIT 1',
                [$local]
            ) ?: DB::val(
                'SELECT id FROM `' . tbl('customers') . '` WHERE phone = ? AND deleted_at IS NULL LIMIT 1',
                [$local]
            );
        }
        $orderId = null;
        if ($text !== '' && preg_match('/[A-Z0-9][A-Z0-9\-\/]{3,39}/i', $text, $m)) {
            $orderId = DB::val(
                'SELECT id FROM `' . tbl('orders') . '` WHERE job_no = ? AND deleted_at IS NULL LIMIT 1',
                [trim($m[0], '-/')]
            );
        }
        return [$customerId ? (int)$customerId : null, $orderId ? (int)$orderId : null];
    }

    private function ok(string $note): never
    {
        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'note' => $note]);
        exit;
    }
}

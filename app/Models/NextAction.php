<?php
declare(strict_types=1);

namespace App\Models;

/**
 * What is actually left to do on an order.
 *
 * A status column says where a job has reached. It does not say what somebody has to pick
 * up and do about it, and those are different questions: "Proof Sent" on a job nobody has
 * chased for four days is not the same as "Proof Sent" from this morning, and neither
 * reads as an instruction.
 *
 * So this works it out from the real state of the order's own items — who has been
 * assigned, which proof is the latest and what the customer did with it, what is overdue,
 * and what money is still outstanding — and returns plain lines of work, most pressing
 * first. The same list is shown on hover in the Orders table and can be reused anywhere
 * else the question comes up.
 *
 * Nothing here writes, and nothing here decides policy: it reports.
 */
class NextAction
{
    /** Tones, worst first. The order of this array is the order lines come out in. */
    private const TONE_RANK = ['danger' => 0, 'warning' => 1, 'info' => 2, 'muted' => 3, 'done' => 4];

    /**
     * @param array<string,mixed>            $order the orders row
     * @param array<int,array<string,mixed>> $items its order_items rows, each optionally
     *                                              carrying proof_status / proof_sent_at
     *                                              for the newest proof on that item
     * @return array<int,array{text:string,tone:string,icon:string}>
     */
    public static function forOrder(array $order, array $items): array
    {
        $out = [];
        $live = array_values(array_filter($items, fn($i) => (string)$i['status'] !== 'cancelled'));

        if ((string)$order['status'] === 'cancelled' || !empty($order['is_cancelled'])) {
            return [self::line('This order is cancelled.', 'muted', 'x-circle')];
        }
        if (!$live) {
            return [self::line('Every job in this order is cancelled.', 'muted', 'x-circle')];
        }

        // 1. A public order nobody has looked at yet. Everything else waits on this, because
        //    the rates and the sizes on it have not been checked by anyone.
        if (!empty($order['needs_review'])) {
            $out[] = self::line('New order — check the rates and confirm it.', 'warning', 'patch-question');
        }

        // 2. The date, before anything else of the same urgency. A job four days past its
        //    promised date is the first thing to say about it, whatever stage it is at.
        $due = (string)($order['due_date'] ?? '');
        if ($due !== '' && !Status::isFinal((string)$order['status'])) {
            $days = self::daysUntil($due);
            if ($days !== null) {
                if ($days < 0) {
                    $out[] = self::line(
                        abs($days) === 1 ? 'One day past the promised date.' : abs($days) . ' days past the promised date.',
                        'danger',
                        'alarm'
                    );
                } elseif ($days === 0) {
                    $out[] = self::line('Promised for today.', 'warning', 'alarm');
                } elseif ($days === 1) {
                    $out[] = self::line('Promised for tomorrow.', 'info', 'calendar-event');
                }
            }
        }

        // 3. The design loop, counted by what each job is waiting for rather than listed
        //    one by one: "3 jobs need a designer" is a job for the morning, three separate
        //    lines saying the same thing is noise.
        $buckets = [
            'noDesigner' => 0, 'notStarted' => 0, 'designing' => 0,
            'proofDue' => 0, 'awaitingReply' => 0, 'changes' => 0,
            'toPrint' => 0, 'printing' => 0, 'finishing' => 0, 'toDeliver' => 0,
        ];
        $oldestWait = null;   // how long the customer has had the oldest unanswered proof
        $revisions = 0;

        foreach ($live as $item) {
            $status = (string)$item['status'];
            $needsDesign = !empty($item['requires_design']);
            $revisions = max($revisions, (int)($item['revision_count'] ?? 0));

            if ($needsDesign && empty($item['assigned_designer_id']) && Status::isDesignStage($status)) {
                $buckets['noDesigner']++;
                continue;   // the designer comes before anything else on that job
            }
            switch ($status) {
                case 'design_pending':
                    $buckets['notStarted']++;
                    break;
                case 'design_in_progress':
                    // Assigned and being worked on. A proof row that exists but was never
                    // sent is not a proof the customer has seen, so sent_at decides this,
                    // not the proof's own status column.
                    empty($item['proof_sent_at']) ? $buckets['proofDue']++ : $buckets['designing']++;
                    break;
                case 'proof_sent':
                    $buckets['awaitingReply']++;
                    $sent = (string)($item['proof_sent_at'] ?? '');
                    if ($sent !== '') {
                        $days = self::daysSince($sent);
                        $oldestWait = $oldestWait === null ? $days : max($oldestWait, $days);
                    }
                    break;
                case 'change_requested':
                    $buckets['changes']++;
                    break;
                case 'design_approved':
                case 'ready_for_print':
                    $buckets['toPrint']++;
                    break;
                case 'printing':
                    $buckets['printing']++;
                    break;
                case 'post_press':
                    $buckets['finishing']++;
                    break;
                case 'ready_for_delivery':
                    $buckets['toDeliver']++;
                    break;
            }
        }

        $n = fn(int $c, string $one, string $many): string => $c === 1 ? $one : $c . ' ' . $many;

        if ($buckets['changes']) {
            $out[] = self::line(
                $n($buckets['changes'], 'The customer asked for changes', 'jobs have changes asked for')
                    . ' — redo the proof.',
                'danger',
                'arrow-counterclockwise'
            );
        }
        if ($buckets['noDesigner']) {
            $out[] = self::line(
                $n($buckets['noDesigner'], 'A job needs a designer', 'jobs need a designer') . '.',
                'warning',
                'person-plus'
            );
        }
        if ($buckets['notStarted']) {
            $out[] = self::line(
                $n($buckets['notStarted'], 'Design not started yet', 'designs not started yet') . '.',
                'warning',
                'pencil'
            );
        }
        if ($buckets['proofDue']) {
            $out[] = self::line(
                $n($buckets['proofDue'], 'A proof has not gone out yet', 'proofs have not gone out yet') . '.',
                'warning',
                'send'
            );
        }
        if ($buckets['awaitingReply']) {
            $wait = $oldestWait !== null && $oldestWait >= 2
                ? ' Waiting ' . $oldestWait . ' days — worth a reminder.'
                : '';
            $out[] = self::line(
                $n($buckets['awaitingReply'], 'Waiting for the customer to approve a proof',
                    'proofs are waiting for the customer') . '.' . $wait,
                $oldestWait !== null && $oldestWait >= 2 ? 'warning' : 'info',
                'hourglass-split'
            );
        }
        if ($buckets['designing']) {
            $out[] = self::line($n($buckets['designing'], 'A design is being worked on', 'designs are being worked on') . '.', 'info', 'brush');
        }
        if ($buckets['toPrint']) {
            $out[] = self::line($n($buckets['toPrint'], 'Approved — ready to print', 'jobs are approved and ready to print') . '.', 'info', 'printer');
        }
        if ($buckets['printing']) {
            $out[] = self::line($n($buckets['printing'], 'On the machine now', 'jobs are on the machine now') . '.', 'info', 'gear');
        }
        if ($buckets['finishing']) {
            $out[] = self::line($n($buckets['finishing'], 'In finishing', 'jobs are in finishing') . '.', 'info', 'scissors');
        }
        if ($buckets['toDeliver']) {
            $out[] = self::line(
                $n($buckets['toDeliver'], 'Ready — tell the customer to collect it', 'jobs are ready for collection') . '.',
                'warning',
                'bag-check'
            );
        }

        // 4. Too many rounds of changes is a conversation to have, not a stage to wait out.
        $threshold = \App\Core\Settings::getInt('revision_flag_threshold', 3);
        if ($threshold > 0 && $revisions >= $threshold) {
            $out[] = self::line(
                'This design has been through ' . $revisions . ' rounds of changes — worth a phone call.',
                'warning',
                'exclamation-triangle'
            );
        }

        // 5. Money. A balance on something already handed over is the one worth chasing.
        $balance = (float)($order['balance_amount'] ?? 0);
        if ($balance > 0.009) {
            $handedOver = in_array((string)$order['status'], ['delivered', 'completed'], true);
            $out[] = self::line(
                fmt_money($balance) . ($handedOver
                    ? ' still owed on a job already handed over — collect it.'
                    : ' to collect before this goes out.'),
                $handedOver ? 'danger' : 'info',
                'cash-coin'
            );
        } elseif ($balance < -0.009) {
            $out[] = self::line(fmt_money(abs($balance)) . ' paid over — refund or hold as advance.', 'warning', 'cash-coin');
        }

        if (!$out) {
            $out[] = self::line('Nothing outstanding.', 'done', 'check-circle');
        }

        // Most pressing first; within one tone, the order they were written above, which
        // follows the order the shop works in.
        usort($out, function (array $a, array $b): int {
            $r = self::TONE_RANK[$a['tone']] <=> self::TONE_RANK[$b['tone']];
            return $r !== 0 ? $r : $a['seq'] <=> $b['seq'];
        });
        return array_map(
            fn(array $l) => ['text' => $l['text'], 'tone' => $l['tone'], 'icon' => $l['icon']],
            $out
        );
    }

    /** @return array{text:string,tone:string,icon:string,seq:int} */
    private static function line(string $text, string $tone, string $icon): array
    {
        static $seq = 0;
        return ['text' => $text, 'tone' => $tone, 'icon' => $icon, 'seq' => $seq++];
    }

    /**
     * Whole days from today until $date — negative when it has gone by.
     *
     * Both sides are pinned to midnight in the shop's own timezone, so "promised for
     * today" does not become "one day late" because the clock passed midnight in UTC.
     */
    private static function daysUntil(string $date): ?int
    {
        try {
            $tz = new \DateTimeZone(date_default_timezone_get());
            $then = new \DateTimeImmutable($date, $tz);
            $today = new \DateTimeImmutable('today', $tz);
            return (int)$today->diff($then->setTime(0, 0))->format('%r%a');
        } catch (\Throwable) {
            return null;
        }
    }

    private static function daysSince(string $datetime): int
    {
        $d = self::daysUntil($datetime);
        return $d === null ? 0 : max(0, -$d);
    }
}

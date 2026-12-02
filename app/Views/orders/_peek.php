<?php
/**
 * The hover card for one row of the Orders list.
 *
 * Read top to bottom it answers, in order: who is this and how urgent, what has to be
 * done, what is in the order, what has been paid, and who is holding it. That order is
 * deliberate — the thing somebody has to act on comes before the detail they would only
 * read if they were already acting.
 *
 * Rendered with no layout and dropped straight into the page by app.js.
 */
use App\Core\Acl;
use App\Core\Csrf;
use App\Models\Status;

$overdue = Status::isOverdue($order['due_date'], (string)$order['status']);
$live = array_values(array_filter($items, fn($i) => (string)$i['status'] !== 'cancelled'));
$cancelled = count($items) - count($live);
$qty = fn($v) => rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
?>
<div class="kp-peek-head">
  <div class="kp-peek-title">
    <a href="<?= e(admin_url('orders/' . $order['id'])) ?>"><?= e($customer['name'] ?? '—') ?></a>
    <?= priority_badge($order['priority']) ?>
    <?php if (!empty($order['needs_review'])): ?><span class="badge bg-info">Needs review</span><?php endif; ?>
  </div>
  <div class="kp-peek-sub">
    <code><?= e($order['job_no']) ?></code>
    <?php if (!empty($customer['phone'])): ?>· <?= e($customer['phone']) ?><?php endif; ?>
    <?php if (!empty($customer['city'])): ?>· <?= e($customer['city']) ?><?php endif; ?>
  </div>
  <div class="kp-peek-sub">
    <span class="badge bg-<?= e(Status::color((string)$order['status'])) ?>"><?= e(Status::label((string)$order['status'])) ?></span>
    Taken <?= e(fmt_date($order['order_date'])) ?>
    · <span class="<?= $overdue ? 'kp-peek-late' : '' ?>">Due <?= e(fmt_date($order['due_date'], true)) ?></span>
  </div>
</div>

<?php // What somebody has to pick up and do. The whole reason this card exists. ?>
<div class="kp-peek-block">
  <h6>To do</h6>
  <ul class="kp-peek-todo">
    <?php foreach ($todo as $line): ?>
      <li class="t-<?= e($line['tone']) ?>">
        <i class="bi bi-<?= e($line['icon']) ?>" aria-hidden="true"></i>
        <span><?= e($line['text']) ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
</div>

<div class="kp-peek-block">
  <h6><?= count($live) ?> <?= count($live) === 1 ? 'job' : 'jobs' ?> in this order<?php
    if ($cancelled): ?> <span class="text-muted fw-normal">· <?= $cancelled ?> cancelled</span><?php endif; ?></h6>
  <ul class="kp-peek-items">
    <?php foreach (array_slice($items, 0, 6) as $item):
        $isCancelled = (string)$item['status'] === 'cancelled'; ?>
      <li<?= $isCancelled ? ' class="is-cancelled"' : '' ?>>
        <div class="kp-peek-item-top">
          <span class="nm"><?= e($item['item_name_snapshot']) ?></span>
          <span class="badge bg-<?= e(Status::color((string)$item['status'])) ?>"><?= e(Status::label((string)$item['status'])) ?></span>
          <span class="amt"><?= e(fmt_money($item['line_total'])) ?></span>
        </div>
        <div class="kp-peek-item-sub">
          <?php
          // Size only where there is one — a per-piece job has no feet and inches.
          $bits = [];
          if ((float)$item['total_sqft'] > 0) {
              $bits[] = $qty($item['width_ft']) . ' × ' . $qty($item['height_ft']) . ' ft'
                  . ' (' . $qty($item['total_sqft']) . ' sq.ft)';
          }
          $bits[] = 'Qty ' . $qty($item['qty']) . ' ' . (string)$item['unit'];
          $bits[] = 'Rate ' . fmt_money($item['rate']) . ((int)$item['rate_overridden'] ? ' (edited)' : '');
          echo e(implode(' · ', $bits));
          ?>
        </div>
        <div class="kp-peek-item-sub">
          <?php if (!empty($item['designer_name'])): ?>
            <i class="bi bi-person" aria-hidden="true"></i> <?= e($item['designer_name']) ?>
          <?php elseif (!empty($item['requires_design'])): ?>
            <span class="kp-peek-gap"><i class="bi bi-person-dash" aria-hidden="true"></i> no designer</span>
          <?php endif; ?>
          <?php if (!empty($item['production_name'])): ?>
            · <i class="bi bi-tools" aria-hidden="true"></i> <?= e($item['production_name']) ?>
          <?php endif; ?>
          <?php if (!empty($item['proof_status'])):
            // The proofs table calls an unanswered proof "pending", which on screen reads
            // as "not done yet" — the opposite of the truth once it has actually gone out.
            // What sent_at says is what matters here.
            $sent = !empty($item['proof_sent_at']);
            $proofWords = match ((string)$item['proof_status']) {
                'pending' => $sent ? 'waiting for a reply' : 'not sent yet',
                'approved' => 'approved',
                'change_requested' => 'changes asked for',
                'superseded' => 'replaced by a newer one',
                default => str_replace('_', ' ', (string)$item['proof_status']),
            };
            ?>
            · <i class="bi bi-image" aria-hidden="true"></i> Proof v<?= (int)$item['proof_version'] ?>
            <?= e($proofWords) ?><?php if ($sent): ?>, sent <?= e(fmt_date($item['proof_sent_at'])) ?><?php endif; ?>
          <?php endif; ?>
          <?php if ((int)$item['revision_count'] > 0): ?>
            · <?= (int)$item['revision_count'] ?> change<?= (int)$item['revision_count'] === 1 ? '' : 's' ?>
          <?php endif; ?>
          <?php if (!empty($item['counter_approved_at'])): ?>
            · <i class="bi bi-check2" aria-hidden="true"></i> approved at the counter
          <?php endif; ?>
        </div>
        <?php if (!empty($item['spec_text'])): ?>
          <div class="kp-peek-item-sub kp-peek-spec"><?= e($item['spec_text']) ?></div>
        <?php endif; ?>
        <?php if (!empty($item['special_instructions'])): ?>
          <div class="kp-peek-item-sub kp-peek-spec"><i class="bi bi-sticky" aria-hidden="true"></i> <?= e($item['special_instructions']) ?></div>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
    <?php if (count($items) > 6): ?>
      <li class="kp-peek-more">…and <?= count($items) - 6 ?> more — open the order to see them all.</li>
    <?php endif; ?>
  </ul>
</div>

<div class="kp-peek-block">
  <h6>Money</h6>
  <table class="kp-peek-money">
    <tr><td>Subtotal</td><td><?= e(fmt_money($order['subtotal'])) ?></td></tr>
    <?php if ((float)$order['discount_amount'] > 0): ?>
      <tr><td>Discount</td><td>− <?= e(fmt_money($order['discount_amount'])) ?></td></tr>
    <?php endif; ?>
    <?php if ((float)$order['tax_amount'] > 0): ?>
      <tr><td>GST</td><td><?= e(fmt_money($order['tax_amount'])) ?></td></tr>
    <?php endif; ?>
    <?php if ((float)$order['delivery_charge'] > 0): ?>
      <tr><td>Delivery</td><td><?= e(fmt_money($order['delivery_charge'])) ?></td></tr>
    <?php endif; ?>
    <?php if (abs((float)$order['round_off']) > 0.009): ?>
      <tr><td>Round off</td><td><?= e(fmt_money($order['round_off'])) ?></td></tr>
    <?php endif; ?>
    <tr class="t"><td>Total</td><td><?= e(fmt_money($order['total'])) ?></td></tr>
    <tr><td>Paid</td><td><?= e(fmt_money($order['paid_amount'])) ?></td></tr>
    <tr class="<?= (float)$order['balance_amount'] > 0.009 ? 'b-due' : 'b-clear' ?>">
      <td>Balance</td><td><?= e(fmt_money($order['balance_amount'])) ?></td></tr>
  </table>
  <?php if ($lastPayment): ?>
    <div class="kp-peek-sub">Last paid <?= e(fmt_money($lastPayment['amount'])) ?>
      by <?= e((string)$lastPayment['mode']) ?> on <?= e(fmt_date($lastPayment['paid_at'])) ?></div>
  <?php else: ?>
    <div class="kp-peek-sub kp-peek-gap">No payment taken yet.</div>
  <?php endif; ?>
</div>

<div class="kp-peek-block">
  <h6>Handling</h6>
  <div class="kp-peek-sub">
    <?= (string)$order['delivery_type'] === 'delivery' ? 'Deliver to the customer' : 'Customer collects' ?>
    <?php if ($branchName !== ''): ?> · <?= e($branchName) ?><?php endif; ?>
    <?php if (!empty($order['source'])): ?> · came in by <?= e(str_replace('_', ' ', (string)$order['source'])) ?><?php endif; ?>
  </div>
  <?php if ((string)$order['delivery_type'] === 'delivery' && !empty($order['delivery_address'])): ?>
    <div class="kp-peek-sub"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e($order['delivery_address']) ?></div>
  <?php endif; ?>
  <?php if ($who['taken_by'] !== '' || $who['accepted_by'] !== ''): ?>
    <div class="kp-peek-sub">
      <?php if ($who['taken_by'] !== ''): ?>Taken by <?= e($who['taken_by']) ?><?php endif; ?>
      <?php if ($who['accepted_by'] !== ''): ?> · accepted by <?= e($who['accepted_by']) ?><?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if (!empty($customer['gstin'])): ?>
    <div class="kp-peek-sub">GSTIN <?= e($customer['gstin']) ?></div>
  <?php endif; ?>
</div>

<?php if (!empty($order['customer_note']) || !empty($order['internal_note'])): ?>
<div class="kp-peek-block">
  <h6>Notes</h6>
  <?php if (!empty($order['customer_note'])): ?>
    <div class="kp-peek-note"><i class="bi bi-chat-left-quote" aria-hidden="true"></i> <?= e($order['customer_note']) ?></div>
  <?php endif; ?>
  <?php if (!empty($order['internal_note'])): ?>
    <div class="kp-peek-note is-internal"><i class="bi bi-lock" aria-hidden="true"></i> <?= e($order['internal_note']) ?>
      <span class="kp-peek-gap">(staff only)</span></div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php // The things you would open the order to do. Put here so a row can be dealt with
// without leaving the list at all. ?>
<div class="kp-peek-actions">
  <a class="btn btn-sm btn-primary" href="<?= e(admin_url('orders/' . $order['id'])) ?>">
    <i class="bi bi-eye" aria-hidden="true"></i> Open</a>
  <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= e(admin_url('orders/' . $order['id'] . '/job-card')) ?>">
    <i class="bi bi-printer" aria-hidden="true"></i> Job card</a>
  <?php if (Acl::can('order.edit')): ?>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(admin_url('orders/' . $order['id'] . '/edit')) ?>">
      <i class="bi bi-pencil" aria-hidden="true"></i> Edit</a>
  <?php endif; ?>
  <?php if (Acl::can('payment.create') && (float)$order['balance_amount'] > 0.009): ?>
    <a class="btn btn-sm btn-outline-success" href="<?= e(admin_url('orders/' . $order['id'] . '#payments')) ?>">
      <i class="bi bi-cash-coin" aria-hidden="true"></i> Take payment</a>
  <?php endif; ?>
  <?php $wa = normalize_phone((string)($customer['phone'] ?? '')); ?>
  <?php if ($wa): ?>
    <?php // Everything above this card, sent to the customer's own phone — the sizes, the
    // rates, what each line comes to and what is left to pay. Asks first, because it goes
    // out to somebody else the moment it is pressed. ?>
    <form method="post" class="d-inline" action="<?= e(admin_url('orders/' . $order['id'] . '/job-card-whatsapp')) ?>"
          data-confirm="Send the full job card for <?= e($order['job_no']) ?> to <?= e((string)$customer['name']) ?> on WhatsApp?">
      <?= Csrf::field() ?>
      <?php // Filled in by app.js with the page this card was opened from; this fragment's
      // own address is a layout-less snippet and would be a dead end to return to. ?>
      <input type="hidden" name="back" value="<?= e(admin_url('orders')) ?>" data-back-here>
      <button class="btn btn-sm btn-success">
        <i class="bi bi-whatsapp" aria-hidden="true"></i> Send job card</button>
    </form>
    <a class="btn btn-sm btn-outline-success" target="_blank" href="https://wa.me/<?= e($wa) ?>"
       title="Open a chat with this customer">
      <i class="bi bi-chat-dots" aria-hidden="true"></i> Chat</a>
  <?php endif; ?>
</div>

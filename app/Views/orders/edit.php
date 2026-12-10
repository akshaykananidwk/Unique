<?php use App\Core\Csrf; $title = 'Edit ' . $order['job_no']; ?>
<h4 class="mb-1">Edit <?= e($order['job_no']) ?> <small class="text-muted fs-6"><?= e($customer['name']) ?> · <?= e($customer['phone']) ?></small></h4>
<p class="text-muted small">Every field is editable — add or remove items, change the name, quantity, size or rate. Amounts and the grand total update as you type, and are recalculated on the server when you save.</p>

<form id="orderEditForm" method="post" action="<?= e(admin_url('orders/' . $order['id'] . '/update')) ?>"
      enctype="multipart/form-data">
  <?= Csrf::field() ?>
  <input type="hidden" name="items_json" id="items_json">

  <!-- Order-level fields -->
  <div class="card mb-3"><div class="card-body row g-2">
    <div class="col-md-3"><label class="form-label">Job No</label>
      <input name="job_no" class="form-control" maxlength="40" value="<?= e($order['job_no']) ?>" required>
      <div class="form-text">Editable any time — must stay unique.</div></div>
    <div class="col-md-3"><label class="form-label">Order Date</label>
      <input type="datetime-local" name="order_date" class="form-control"
             value="<?= e($order['order_date'] ? date('Y-m-d\TH:i', strtotime($order['order_date'])) : '') ?>"></div>
    <div class="col-md-3"><label class="form-label">Due Date</label>
      <input type="datetime-local" name="due_date" class="form-control"
             value="<?= e($order['due_date'] ? date('Y-m-d\TH:i', strtotime($order['due_date'])) : '') ?>"></div>
    <div class="col-md-3"><label class="form-label">Priority</label>
      <select name="priority" class="form-select">
        <?php foreach (['normal', 'urgent', 'rush'] as $p): ?>
          <option value="<?= $p ?>" <?= $order['priority'] === $p ? 'selected' : '' ?>><?= ucfirst($p) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-md-3"><label class="form-label">Accepted By</label>
      <select name="accepted_by_user_id" class="form-select">
        <option value="">— not set —</option>
        <?php foreach ($staff as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= (int)($order['accepted_by_user_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-md-3"><label class="form-label">Delivery Charge</label>
      <input type="number" step="0.01" min="0" id="delivery_charge" name="delivery_charge" class="form-control" value="<?= e($order['delivery_charge']) ?>"></div>
    <div class="col-md-3"><label class="form-label">Delivery Type</label>
      <select name="delivery_type" class="form-select">
        <option value="pickup" <?= $order['delivery_type'] === 'pickup' ? 'selected' : '' ?>>Pickup</option>
        <option value="delivery" <?= $order['delivery_type'] === 'delivery' ? 'selected' : '' ?>>Delivery</option>
      </select></div>
    <div class="col-md-3"><label class="form-label">Delivery Address</label>
      <input name="delivery_address" class="form-control" value="<?= e($order['delivery_address']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Customer Note</label>
      <input name="customer_note" class="form-control" value="<?= e($order['customer_note']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Internal Note</label>
      <input name="internal_note" class="form-control" value="<?= e($order['internal_note']) ?>"></div>
  </div></div>

  <!-- Items -->
  <div class="card mb-3"><div class="card-body">
    <div class="d-flex justify-content-between align-items-center">
      <h6 class="text-uppercase text-muted small mb-0">Items</h6>
      <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#itemModal"><i class="bi bi-plus-lg"></i> Add Item</button>
    </div>
    <div class="table-responsive mt-2">
      <table class="table table-sm align-middle table-mobile kp-lines">
        <thead><tr>
          <th style="min-width:190px">Item</th>
          <th style="width:90px">Qty</th>
          <th style="width:90px">Width</th>
          <th style="width:90px">Height</th>
          <th style="width:95px">Sq. Ft.</th>
          <th style="width:105px">Rate ₹</th>
          <th style="width:85px">GST %</th>
          <th style="width:120px" class="text-end">Amount</th>
          <th style="width:88px"></th>
        </tr></thead>
        <tbody id="itemsBody"></tbody>
      </table>
    </div>
    <div class="form-text">Foot × foot items: Qty × Width × Height = Sq. Ft., then × Rate = Amount.<br>
      Tap an item name (or the <i class="bi bi-pencil"></i> button) to change its category, name, size or options.</div>
  </div></div>

  <!-- Reference files: the photo, artwork or old bill the customer handed over -->
  <div class="card mb-3"><div class="card-body">
    <h6 class="text-uppercase text-muted small">Reference Files</h6>

    <?php if ($attachments): ?>
      <div class="row g-2 mb-3">
        <?php foreach ($attachments as $a):
          $isImage = str_starts_with((string)$a['mime'], 'image/');
          $url = upload_url($a['file_path']);
        ?>
          <div class="col-6 col-md-3 col-lg-2">
            <div class="border rounded p-2 h-100 d-flex flex-column">
              <!-- fixed-height preview box so the cards line up whatever the image size -->
              <a href="<?= e($url) ?>" target="_blank" rel="noopener"
                 class="text-decoration-none d-flex align-items-center justify-content-center mb-1"
                 style="height:90px">
                <?php if ($isImage): ?>
                  <img src="<?= e($url) ?>" alt="<?= e($a['original_name']) ?>"
                       class="rounded" style="max-height:90px;max-width:100%;object-fit:contain">
                <?php else: ?>
                  <i class="bi bi-file-earmark-text fs-1"></i>
                <?php endif; ?>
              </a>
              <div class="small text-truncate" title="<?= e($a['original_name']) ?>">
                <a href="<?= e($url) ?>" target="_blank" rel="noopener"><?= e($a['original_name'] ?: basename((string)$a['file_path'])) ?></a>
              </div>
              <div class="small text-muted mb-1"><?= number_format((int)$a['size_bytes'] / 1024, 0) ?> KB</div>
              <button type="button" class="btn btn-sm btn-outline-danger mt-auto kp-file-remove"
                      data-id="<?= (int)$a['id'] ?>" title="Remove this file">
                <i class="bi bi-trash"></i> Remove
              </button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <!-- Ticked files are deleted when the order is saved, so nothing goes before you mean it -->
      <div id="removeFilesBox"></div>
    <?php endif; ?>

    <input type="file" name="reference_files[]" id="referenceFiles" class="form-control" multiple
           accept="<?= e('.' . implode(',.', App\Core\Uploader::ARTWORK)) ?>">
    <div class="form-text">
      Add as many as you like — photos, PDF, CorelDRAW, AI, PSD, Word, Excel, fonts, ZIP.
      They are saved when you press <strong>Save Changes</strong>.
    </div>
    <div id="fileList" class="small mt-2"></div>
  </div></div>

  <!-- Totals -->
  <div class="card mb-3"><div class="card-body">
    <div class="row justify-content-end">
      <div class="col-md-5">
        <table class="table table-sm mb-0">
          <tr><td>Subtotal</td><td class="text-end" id="sumSubtotal">₹0.00</td></tr>
          <tr><td>GST</td><td class="text-end" id="sumTax">₹0.00</td></tr>
          <tr><td>Delivery</td><td class="text-end" id="sumDelivery">₹0.00</td></tr>
          <tr class="fw-bold fs-5"><td>Total</td><td class="text-end" id="sumTotal">₹0.00</td></tr>
          <tr><td>Already Paid</td><td class="text-end text-success"><?= e(fmt_money($order['paid_amount'])) ?></td></tr>
          <tr class="fw-semibold"><td>Balance</td><td class="text-end" id="sumDue">₹0.00</td></tr>
        </table>
      </div>
    </div>
  </div></div>

  <div class="sticky-actions d-flex gap-2">
    <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-check-lg"></i> Save Changes</button>
    <a href="<?= e(admin_url('orders/' . $order['id'])) ?>" class="btn btn-outline-secondary">Cancel</a>
  </div>
</form>

<!-- Add Item modal (identical to New Order) -->
<div class="modal fade" id="itemModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-fullscreen-md-down">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Add Item</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-5"><label class="form-label">Category *</label>
            <select id="modalCategory" class="form-select" data-searchable="Type to search, e.g. LED">
              <option value="">— Select category —</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>" data-mode="<?= e($c['calc_mode'] ?? 'simple') ?>"><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="col-md-7"><label class="form-label">Item Name *</label>
            <input id="modalItemName" class="form-control" list="itemNameSuggest" autocomplete="off"
                   placeholder="e.g. Flex Banner, Star Flex, Vinyl, Sunboard, PVC…">
            <datalist id="itemNameSuggest"></datalist></div>
        </div>
        <div class="row g-2 mb-2 kp-component-wrap" style="display:none">
          <div class="col-md-7"><label class="form-label">Component</label>
            <select id="modalComponent" class="form-select"></select>
            <div class="form-text">Pick a ready component, or choose Custom and type any name.</div></div>
          <div class="col-md-5"><label class="form-label">Unit</label>
            <input id="modalUnit" class="form-control" maxlength="40" placeholder="pcs / sqft / ft / nag"></div>
        </div>
        <div id="modalOptions" class="border-top pt-2"></div>
        <?php // Feet or inches — the same shop takes both, and the customer decides which
        // he says. Only how the size is TYPED changes; the rate stays per sq.ft either way. ?>
        <div class="row g-2 pt-2 kp-sqft-only">
          <div class="col-12">
            <label class="form-label mb-1">Size given in</label>
            <div class="btn-group btn-group-sm d-block" role="group" aria-label="Size unit">
              <input type="radio" class="btn-check" name="modalSizeUnit" id="sizeUnitFtE" value="sqft" checked>
              <label class="btn btn-outline-secondary" for="sizeUnitFtE">Feet &nbsp;ft × ft</label>
              <input type="radio" class="btn-check" name="modalSizeUnit" id="sizeUnitInE" value="inch">
              <label class="btn btn-outline-secondary" for="sizeUnitInE">Inches &nbsp;in × in</label>
            </div>
          </div>
        </div>
        <div class="row g-2 border-top pt-3 align-items-end">
          <div class="col-4 col-md-2"><label class="form-label">Qty *</label>
            <input type="number" step="any" min="0" id="modalQty" class="form-control" value="1"></div>
          <div class="col-4 col-md-2 kp-sqft-only"><label class="form-label">Width <span class="kp-size-unit">ft</span></label>
            <input type="number" step="any" min="0" id="modalWidth" class="form-control" value="0"></div>
          <div class="col-4 col-md-2 kp-sqft-only"><label class="form-label">Height <span class="kp-size-unit">ft</span></label>
            <input type="number" step="any" min="0" id="modalHeight" class="form-control" value="0"></div>
          <div class="col-4 col-md-2 kp-sqft-only"><label class="form-label">Sq. Ft.</label>
            <input id="modalSqft" class="form-control-plaintext fw-semibold ps-2" readonly value="0"></div>
          <div class="col-4 col-md-2"><label class="form-label">Rate ₹ *</label>
            <input type="number" step="any" min="0" id="modalRate" class="form-control" value="0"></div>
          <div class="col-4 col-md-2"><label class="form-label">GST %</label>
            <input type="number" step="any" min="0" max="100" id="modalGst" class="form-control" value="0"
                   title="Optional — leave 0 for no GST"></div>
          <div class="col-4 col-md-2"><label class="form-label">Due Date</label>
            <input type="datetime-local" id="modalDue" class="form-control"></div>
          <?php // Same default as the new-order form: whoever is logged in is usually the
          // one doing the job, so their own name is already chosen. A visible default in a
          // dropdown, not the system assigning work behind their back. A line already in
          // the order keeps whoever it was given to — that is filled in when it is opened.
          $myDesignerId = 0;
          foreach ($designers as $d) {
              if ((int)$d['id'] === (int)($user['id'] ?? 0)) {
                  $myDesignerId = (int)$d['id'];
                  break;
              }
          } ?>
          <div class="col-12 col-md-6" id="modalDesignerWrap"><label class="form-label">Designer (optional)</label>
            <select id="modalDesigner" class="form-select" data-default="<?= $myDesignerId ?: '' ?>">
              <option value="">— Nobody yet —</option>
              <?php foreach ($designers as $d): ?>
                <option value="<?= (int)$d['id'] ?>" <?= (int)$d['id'] === $myDesignerId ? 'selected' : '' ?>><?= e($d['name']) ?><?= (int)$d['id'] === $myDesignerId ? ' — me' : '' ?></option>
              <?php endforeach; ?>
            </select>
            <?php if ($myDesignerId): ?>
              <div class="form-text">Set to you — change it if somebody else is doing this one.</div>
            <?php endif; ?></div>
          <div class="col-12 col-md-6"><label class="form-label">Special instructions</label>
            <input id="modalInstructions" class="form-control"></div>
        </div>
      </div>
      <div class="modal-footer justify-content-between">
        <div class="fs-5">Amount: <strong id="modalAmount">₹0.00</strong></div>
        <button type="button" id="modalAdd" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Add to Order</button>
      </div>
    </div>
  </div>
</div>

<script>
window.KP_ALREADY_PAID = <?= (float)$order['paid_amount'] ?>;
window.KP_NAME_SUGGESTIONS = <?= json_encode($nameSuggestions ?? [], JSON_UNESCAPED_UNICODE) ?>;
<?php // Lines as they were typed before a failed save, so nothing has to be re-entered.
$oldItems = json_decode((string)old('items_json', '[]'), true); ?>
window.KP_OLD_ITEMS = <?= json_encode(is_array($oldItems) ? $oldItems : [], JSON_UNESCAPED_UNICODE) ?>;
window.KP_EDIT_ITEMS = <?= json_encode(array_map(function ($oi) {
    $spec = json_decode((string)($oi['spec_json'] ?? '[]'), true);
    return [
        'id' => (int)$oi['id'],
        'category_id' => (int)($oi['category_id'] ?? 0),
        'category_name' => (string)$oi['category_name_snapshot'],
        'calc_mode' => (string)($oi['calc_mode'] ?? 'simple'),
        'unit' => (string)($oi['unit'] ?? ''),
        'item_name' => (string)$oi['item_name_snapshot'],
        'qty' => (float)$oi['qty'],
        'width_ft' => $oi['width_ft'] !== null ? (float)$oi['width_ft'] : null,
        'height_ft' => $oi['height_ft'] !== null ? (float)$oi['height_ft'] : null,
        'total_sqft' => $oi['total_sqft'] !== null ? (float)$oi['total_sqft'] : null,
        'rate' => (float)$oi['rate'],
        'tax_percent' => (float)$oi['tax_percent'],
        'amount' => (float)$oi['amount'],
        'spec' => is_array($spec) ? $spec : [],
        'spec_text' => (string)$oi['spec_text'],
        'requires_design' => (int)$oi['requires_design'],
        'due_date' => $oi['due_date'] ? date('Y-m-d\TH:i', strtotime((string)$oi['due_date'])) : '',
        'designer_id' => $oi['assigned_designer_id'] ? (int)$oi['assigned_designer_id'] : null,
        'special_instructions' => (string)($oi['special_instructions'] ?? ''),
    ];
}, array_values(array_filter($items, fn($oi) => $oi['status'] !== 'cancelled'))), JSON_UNESCAPED_UNICODE) ?>;
</script>

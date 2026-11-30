<?php use App\Core\Acl; use App\Core\Csrf; $title = 'Customers';
$backUrl = admin_url('customers') . ($_GET ? '?' . http_build_query($_GET) : '');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h4 class="mb-0">Customers <span class="text-muted fs-6">(<?= (int)$total ?>)</span></h4>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($customers): ?>
      <button type="button" class="btn btn-outline-secondary btn-sm" id="custSelectAllBtn"
              title="Tick every customer on this page"><i class="bi bi-check2-square"></i> Select all</button>
    <?php endif; ?>
    <?php if (Acl::can('customer.create')): ?>
      <a class="btn btn-primary btn-sm" href="<?= e(admin_url('customers/create')) ?>"><i class="bi bi-plus-lg"></i> Add Customer</a>
    <?php endif; ?>
  </div>
</div>
<form method="get" class="mb-3 d-flex gap-2">
  <input name="q" value="<?= e($q) ?>" class="form-control form-control-sm" style="max-width:280px" placeholder="Company, person or number">
  <button class="btn btn-outline-primary btn-sm">Search</button>
  <?php if ($q !== ''): ?>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(admin_url('customers')) ?>">Clear</a>
  <?php endif; ?>
</form>
<?php if (!$customers): ?>
  <div class="empty-state"><i class="bi bi-people"></i>No customers found.</div>
<?php else: ?>

<?php // Ticked rows go to the delete form as ?ids=… — see wireRowPicking in app.js ?>
<div id="custSelectBar" class="alert alert-primary d-none d-flex flex-wrap align-items-center gap-2 py-2">
  <strong><span id="custSelectCount">0</span> selected</strong>
  <div class="ms-auto d-flex flex-wrap gap-2">
    <?php if (Acl::can('customer.delete')): ?>
      <?php // A customer with a job still running is never deleted — the server skips them
      // and says which, so a sweep cannot quietly orphan live work. ?>
      <form method="post" action="<?= e(admin_url('customers/bulk-delete')) ?>" id="custDeleteForm" class="d-inline">
        <?= Csrf::field() ?>
        <input type="hidden" name="back" value="<?= e($backUrl) ?>">
        <input type="hidden" name="ids" id="custDeleteIds">
        <button class="btn btn-sm btn-danger"><i class="bi bi-trash"></i> Delete selected</button>
      </form>
    <?php endif; ?>
    <button type="button" id="custClearSelected" class="btn btn-sm btn-outline-secondary">Clear</button>
  </div>
</div>

<div class="table-responsive">
<table class="table table-sm table-hover align-middle table-mobile" id="customersTable">
  <thead><tr>
    <th style="width:34px" class="kp-pick">
      <input type="checkbox" class="form-check-input" id="custSelectAll" title="Select everything on this page">
    </th>
    <th>Name</th><th>Main Number</th><th>Contacts</th><th>Type</th><th>Orders</th><th>Outstanding</th><th></th>
  </tr></thead>
  <tbody>
  <?php foreach ($customers as $c): ?>
    <tr>
      <td data-label="Select" class="kp-pick">
        <input type="checkbox" class="form-check-input kp-row-pick" value="<?= (int)$c['id'] ?>"
               aria-label="Select <?= e($c['name']) ?>">
      </td>
      <td data-label="Name"><a href="<?= e(admin_url('customers/' . $c['id'])) ?>" class="fw-semibold"><?= e($c['name']) ?></a>
        <?php if ((int)$c['is_blocked']): ?><span class="badge bg-danger badge-status">Blocked</span><?php endif; ?></td>
      <td data-label="Phone"><?= e($c['phone']) ?></td>
      <td data-label="Contacts">
        <?php $cc = (int)($c['contact_count'] ?? 1); ?>
        <span class="badge bg-<?= $cc > 1 ? 'primary' : 'secondary' ?>"><?= $cc ?> <?= $cc === 1 ? 'person' : 'people' ?></span>
      </td>
      <td data-label="Type"><span class="badge bg-secondary badge-status"><?= e($c['customer_type']) ?></span></td>
      <td data-label="Orders"><?= (int)$c['order_count'] ?></td>
      <td data-label="Outstanding" class="<?= (float)$c['outstanding'] > 0 ? 'text-danger fw-semibold' : '' ?>"><?= e(fmt_money($c['outstanding'])) ?></td>
      <td data-label="">
        <a class="btn btn-sm btn-outline-success" target="_blank" href="https://wa.me/<?= e(normalize_phone($c['phone']) ?? '') ?>"><i class="bi bi-whatsapp"></i></a>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php $pages = (int)ceil($total / $perPage); if ($pages > 1): ?>
<nav><ul class="pagination pagination-sm">
  <?php for ($p = 1; $p <= $pages; $p++): $qs = $_GET; $qs['page'] = $p; ?>
    <li class="page-item <?= $p === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query($qs)) ?>"><?= $p ?></a></li>
  <?php endfor; ?>
</ul></nav>
<?php endif; endif; ?>

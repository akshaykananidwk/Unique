<?php use App\Core\Csrf; use App\Core\View; $title = 'WhatsApp Settings'; ?>
<h4 class="mb-3">WhatsApp</h4>
<?= View::partial('whatsapp/_nav', ['waActive' => 'settings']) ?>

<?php // Linking a number lives at the top because it is the thing that has to work first.
// The QR comes from our own server, which holds the key — the page never sees it. ?>
<div class="card mb-3 border-success-subtle" id="waConnectCard"
     data-provider="<?= e($settings['wa_provider']) ?>"
     data-haskey="<?= $settings['wa_master_key'] !== '' ? '1' : '0' ?>">
  <div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
      <div>
        <h6 class="text-uppercase text-muted small mb-1">Connect WhatsApp</h6>
        <div id="waLinkState" class="fs-5 fw-semibold">Checking…</div>
        <div id="waLinkNote" class="small text-muted">
          Scan once from the phone whose number the shop sends from.
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-success btn-sm" id="waConnectBtn">
          <i class="bi bi-qr-code"></i> Connect / show QR</button>
        <?php if ($settings['wa_device_id'] !== ''): ?>
          <form method="post" action="<?= e(admin_url('whatsapp/device/webhook')) ?>" class="d-inline">
            <?= Csrf::field() ?>
            <button class="btn btn-outline-secondary btn-sm" title="Tell the API where replies should come">
              <i class="bi bi-arrow-repeat"></i> Reply address</button>
          </form>
          <form method="post" action="<?= e(admin_url('whatsapp/device/logout')) ?>" class="d-inline"
                data-confirm="Log this number out of WhatsApp? You can scan again afterwards.">
            <?= Csrf::field() ?><button class="btn btn-outline-warning btn-sm">Log out</button>
          </form>
          <form method="post" action="<?= e(admin_url('whatsapp/device/delete')) ?>" class="d-inline"
                data-confirm="Remove this device completely and free the slot?">
            <?= Csrf::field() ?><button class="btn btn-outline-danger btn-sm">Remove</button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <div class="row g-3 mt-1 align-items-center" id="waQrWrap" hidden>
      <div class="col-auto">
        <img id="waQrImg" alt="WhatsApp QR code" width="240" height="240"
             style="border:1px solid var(--bs-border-color);border-radius:.5rem;background:#fff">
      </div>
      <div class="col">
        <ol class="small mb-0 ps-3">
          <li>ફોનમાં WhatsApp ખોલો</li>
          <li><strong>Linked devices</strong> → <strong>Link a device</strong></li>
          <li>આ QR સ્કેન કરો</li>
        </ol>
        <div class="form-text mt-2">The code changes about once a minute — the picture refreshes on its own.</div>
      </div>
    </div>
    <div id="waConnectMsg" class="small mt-2"></div>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <form method="post" action="<?= e(admin_url('whatsapp/settings')) ?>">
      <?= Csrf::field() ?>
      <div class="card mb-3"><div class="card-body row g-2">
        <div class="col-12 form-check form-switch ms-2">
          <input class="form-check-input" type="checkbox" name="wa_enabled" value="1" id="wae" <?= $settings['wa_enabled'] === '1' ? 'checked' : '' ?>>
          <label class="form-check-label fw-semibold" for="wae">Enable WhatsApp sending (master switch)</label>
        </div>
        <div class="col-12 form-check form-switch ms-2">
          <input class="form-check-input" type="checkbox" name="wa_auto_send" value="1" id="waauto" <?= $settings['wa_auto_send'] === '1' ? 'checked' : '' ?>>
          <label class="form-check-label fw-semibold" for="waauto">Send messages immediately (recommended — no cron needed)</label>
          <div class="form-text ms-1">When on, every message goes out right after the action — you never press “Send pending now”. Leave it on unless you specifically want cron-only sending.</div>
        </div>
        <div class="col-12"><hr class="my-1"></div>
        <div class="col-md-4"><label class="form-label">Which API</label>
          <select name="wa_provider" class="form-select" id="waProvider">
            <option value="v1" <?= $settings['wa_provider'] === 'v1' ? 'selected' : '' ?>>Developer API v1 (QR linking)</option>
            <option value="legacy" <?= $settings['wa_provider'] !== 'v1' ? 'selected' : '' ?>>Old api.php</option>
          </select>
          <div class="form-text">v1 links the number here with a QR and brings replies back.</div></div>
        <div class="col-md-8"><label class="form-label">Master key <small class="text-muted">(mk_… — stored encrypted)</small></label>
          <input name="wa_master_key" class="form-control" autocomplete="off"
                 placeholder="<?= $settings['wa_master_key'] !== '' ? '••••••••  (saved — type to replace)' : 'mk_…' ?>">
          <div class="form-text">Panel → Developer API → Generate master API key. Shown once, so save it there too.</div></div>
        <div class="col-md-8"><label class="form-label">API base</label>
          <input name="wa_api_base" class="form-control" value="<?= e($settings['wa_api_base']) ?>"></div>
        <div class="col-md-4"><label class="form-label">Linked device</label>
          <input class="form-control" value="<?= e($settings['wa_device_id']) ?>" readonly
                 placeholder="— none yet —">
          <div class="form-text">Filled in when you connect above.</div></div>

        <div class="col-12"><hr class="my-1"><div class="small text-muted">Old api.php — only used when it is picked above.</div></div>
        <div class="col-md-8"><label class="form-label">API URL</label>
          <input name="wa_api_url" class="form-control" value="<?= e($settings['wa_api_url']) ?>"></div>
        <div class="col-md-4"><label class="form-label">API Key <small class="text-muted">(stored encrypted)</small></label>
          <input name="wa_api_key" class="form-control" placeholder="<?= $settings['wa_api_key'] !== '' ? '••••••••  (saved — type to replace)' : 'Enter API key' ?>" autocomplete="off"></div>
        <div class="col-md-4"><label class="form-label">Session ID / Device <small class="text-muted">(old api.php)</small></label>
          <input name="wa_session_id" class="form-control" value="<?= e($settings['wa_session_id']) ?>"></div>
        <div class="col-12"><hr class="my-1"></div>
        <div class="col-md-4"><label class="form-label">Country Code</label>
          <input name="wa_country_code" class="form-control" value="<?= e($settings['wa_country_code']) ?>"></div>
        <div class="col-md-4"><label class="form-label">Rate limit (msgs/minute)</label>
          <input type="number" min="1" max="60" name="wa_rate_limit_per_min" class="form-control" value="<?= e($settings['wa_rate_limit_per_min']) ?>">
          <div class="form-text">Keep ≤ 12 — faster risks the number being banned.</div></div>
        <div class="col-md-4"><label class="form-label">Retry attempts</label>
          <input type="number" min="1" max="10" name="wa_max_attempts" class="form-control" value="<?= e($settings['wa_max_attempts']) ?>"></div>
        <div class="col-md-4"><label class="form-label">Quiet hours</label>
          <div class="input-group">
            <input type="time" name="wa_quiet_start" class="form-control" value="<?= e($settings['wa_quiet_start']) ?>">
            <span class="input-group-text">to</span>
            <input type="time" name="wa_quiet_end" class="form-control" value="<?= e($settings['wa_quiet_end']) ?>">
          </div>
          <div class="form-text">Messages inside this window queue until it ends.</div></div>
        <div class="col-12">
          <label class="form-label">Reply address
            <small class="text-muted">(set for you when the number connects)</small>
            <?php if ($settings['wa_webhook_registered'] === '1'): ?>
              <span class="badge bg-success">registered</span>
            <?php endif; ?>
          </label>
          <input class="form-control" readonly value="<?= e($settings['wa_webhook_secret'] !== ''
              ? base_url('wa-hook/' . $settings['wa_webhook_secret'])
              : 'Tick “regenerate webhook secret” and save to create one.') ?>">
          <div class="form-text">Replies land in WhatsApp → Inbound. Regenerating the secret changes this address — press “Reply address” above afterwards.</div>
          <div class="form-check mt-1">
            <input class="form-check-input" type="checkbox" name="regenerate_secret" value="1" id="regen">
            <label class="form-check-label" for="regen">Regenerate webhook secret on save</label>
          </div>
        </div>
      </div></div>
      <button class="btn btn-primary">Save Settings</button>
    </form>
  </div>
  <div class="col-lg-5">
    <!-- Diagnostics: "are my settings correct / why aren't messages going?" -->
    <div class="card mb-3 border-<?= $diagnostics['ok'] ? 'success' : 'warning' ?>"><div class="card-body">
      <h6 class="d-flex justify-content-between align-items-center">
        <span>Status check</span>
        <span class="badge bg-<?= $diagnostics['ok'] ? 'success' : 'warning text-dark' ?>">
          <?= $diagnostics['ok'] ? 'Ready to send' : 'Needs attention' ?>
        </span>
      </h6>
      <ul class="list-unstyled small mb-2">
        <?php foreach ($diagnostics['checks'] as $c): ?>
        <li class="mb-1">
          <span class="text-<?= e($c['level']) ?>"><?= $c['ok'] ? '✔' : ($c['level'] === 'warning' ? '⚠' : '✖') ?></span>
          <strong><?= e($c['label']) ?></strong>
          <?php if ($c['detail']): ?><div class="text-muted ms-3"><?= e($c['detail']) ?></div><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
      <div class="d-flex gap-2 flex-wrap small mb-2">
        <span class="badge bg-secondary">Pending: <?= (int)$diagnostics['counts']['pending'] ?></span>
        <span class="badge bg-success">Sent: <?= (int)$diagnostics['counts']['sent'] ?></span>
        <span class="badge bg-danger">Failed: <?= (int)$diagnostics['counts']['failed'] ?></span>
      </div>
      <div class="d-flex gap-2">
        <form method="post" action="<?= e(admin_url('whatsapp/process-now')) ?>">
          <?= Csrf::field() ?>
          <button class="btn btn-primary btn-sm"><i class="bi bi-send"></i> Send pending now</button>
        </form>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(admin_url('whatsapp/logs')) ?>">View logs</a>
      </div>
      <p class="small text-muted mt-2 mb-0">
        Messages are queued and sent by the master cron, which runs every minute
        (<a href="<?= e(admin_url('system/cron')) ?>">Admin → Cron Jobs</a>). If the cron
        isn't set up yet, use <strong>Send pending now</strong> to send them from here.
      </p>
    </div></div>

    <div class="card"><div class="card-body">
      <h6>Test Send</h6>
      <form method="post" action="<?= e(admin_url('whatsapp/test')) ?>" class="d-flex gap-2">
        <?= Csrf::field() ?>
        <input name="test_number" class="form-control" placeholder="10-digit mobile" required>
        <button class="btn btn-success">Send Test</button>
      </form>
      <p class="small text-muted mt-2 mb-0">Goes straight out, skipping the queue, and shows below exactly what the
        WhatsApp server answered — the quickest way to find out why nothing is arriving.</p>

      <?php // The answer stays on screen after a reload, so a setting can be changed and the
      // test tried again without losing what the last attempt said. ?>
      <?php if (!empty($lastTest)): ?>
        <div class="alert alert-<?= !empty($lastTest['ok']) ? 'success' : 'danger' ?> mt-3 mb-0 py-2">
          <div class="d-flex justify-content-between align-items-start gap-2">
            <strong class="small">
              <?= !empty($lastTest['ok']) ? 'Accepted by the server' : 'Refused by the server' ?>
              — to <?= e((string)($lastTest['to'] ?? '')) ?>
            </strong>
            <span class="small text-muted text-nowrap"><?= e(fmt_date((string)($lastTest['at'] ?? ''), true)) ?></span>
          </div>
          <pre class="small mb-0 mt-1" style="white-space:pre-wrap;word-break:break-word"><?= e((string)($lastTest['response'] ?? '')) ?></pre>
          <?php if (!empty($lastTest['ok'])): ?>
            <div class="small mt-1">If it still did not arrive on the phone, the server took it but WhatsApp did not
              deliver it — usually because the linked phone has gone offline. Check the status above.</div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div></div>
    <div class="alert alert-warning mt-3 small">
      <strong>Security note:</strong> if your API key is the same as the phone number, anyone who knows the number can
      send messages from your account. Generate a long random key (32+ characters) in the provider panel and rotate it
      if it has ever been shared in a chat or screenshot.
    </div>
  </div>
</div>

<?php use App\Core\Acl; use App\Core\Csrf; $title = 'Settings'; ?>
<h4 class="mb-3">Settings</h4>
<?php if (Acl::can('whatsapp.settings') || Acl::can('update.manage')): ?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php if (Acl::can('whatsapp.settings')): ?>
    <a class="btn btn-outline-success btn-sm" href="<?= e(admin_url('whatsapp/settings')) ?>"><i class="bi bi-whatsapp"></i> WhatsApp Settings</a>
    <a class="btn btn-outline-success btn-sm" href="<?= e(admin_url('whatsapp/templates')) ?>"><i class="bi bi-chat-square-text"></i> WhatsApp Templates</a>
  <?php endif; ?>
  <?php if (Acl::can('update.manage')): ?>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(admin_url('system/updates')) ?>"><i class="bi bi-cloud-arrow-down"></i> System Updates</a>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(admin_url('system/backups')) ?>"><i class="bi bi-archive"></i> Backups</a>
  <?php endif; ?>
</div>
<?php endif; ?>
<form method="post" action="<?= e(admin_url('settings')) ?>" enctype="multipart/form-data">
  <?= Csrf::field() ?>
  <div class="card mb-3"><div class="card-body">
    <h6 class="text-uppercase text-muted small">Business</h6>
    <div class="row g-2">
      <div class="col-md-4"><label class="form-label">Business name</label><input name="business_name" class="form-control" value="<?= e($values['business_name']) ?>"></div>
      <div class="col-md-4"><label class="form-label">Tagline</label><input name="business_tagline" class="form-control" value="<?= e($values['business_tagline']) ?>"></div>
      <div class="col-md-4"><label class="form-label">Brand colour</label><input type="color" name="brand_color" class="form-control form-control-color w-100" value="<?= e($values['brand_color'] ?: '#0d6efd') ?>"></div>
      <div class="col-md-6"><label class="form-label">Address</label><input name="business_address" class="form-control" value="<?= e($values['business_address']) ?>"></div>
      <div class="col-md-2"><label class="form-label">City</label><input name="business_city" class="form-control" value="<?= e($values['business_city']) ?>"></div>
      <div class="col-md-2"><label class="form-label">State</label><input name="business_state" class="form-control" value="<?= e($values['business_state']) ?>"></div>
      <div class="col-md-2"><label class="form-label">Pincode</label><input name="business_pincode" class="form-control" value="<?= e($values['business_pincode']) ?>"></div>
      <div class="col-md-3"><label class="form-label">Phone</label><input name="business_phone" class="form-control" value="<?= e($values['business_phone']) ?>"></div>
      <div class="col-md-3"><label class="form-label">WhatsApp</label><input name="business_whatsapp" class="form-control" value="<?= e($values['business_whatsapp']) ?>"></div>
      <div class="col-md-3"><label class="form-label">Email</label><input name="business_email" class="form-control" value="<?= e($values['business_email']) ?>"></div>
      <div class="col-md-3"><label class="form-label">GSTIN</label><input name="business_gstin" class="form-control" value="<?= e($values['business_gstin']) ?>"></div>
      <div class="col-md-3"><label class="form-label">Default GST %</label>
        <input type="number" step="0.01" min="0" max="100" name="default_gst_percent" class="form-control"
               value="<?= e($values['default_gst_percent'] ?? '') ?>" placeholder="e.g. 18">
        <div class="form-text">Applied to every new order line unless the category or the line itself says otherwise.
          Leave blank or 0 for no GST.</div></div>
      <div class="col-md-3"><label class="form-label">Logo <?= $values['business_logo'] ? '<a target="_blank" href="' . e(upload_url($values['business_logo'])) . '">(current)</a>' : '' ?></label>
        <input type="file" name="business_logo" class="form-control" accept="image/*"></div>
      <div class="col-md-3"><label class="form-label">Favicon</label><input type="file" name="business_favicon" class="form-control" accept="image/*,.ico"></div>
      <div class="col-md-6"><label class="form-label">Login page image <?= $values['login_image'] ? '<a target="_blank" href="' . e(upload_url($values['login_image'])) . '">(current)</a>' : '' ?>
        <small class="text-muted">— the models/banner shown on the login page. Use a clear, high-resolution image (people on a white background work best).</small></label>
        <input type="file" name="login_image" class="form-control" accept="image/*"></div>
    </div>
  </div></div>

  <div class="card mb-3"><div class="card-body">
    <h6 class="text-uppercase text-muted small">Locale &amp; format</h6>
    <div class="row g-2">
      <div class="col-md-3"><label class="form-label">Currency symbol</label><input name="currency_symbol" class="form-control" value="<?= e($values['currency_symbol'] ?: '₹') ?>"></div>
      <div class="col-md-3"><label class="form-label">Timezone</label><input name="timezone" class="form-control" value="<?= e($values['timezone'] ?: 'Asia/Kolkata') ?>"></div>
      <div class="col-md-3"><label class="form-label">Date format (PHP)</label><input name="date_format" class="form-control" value="<?= e($values['date_format'] ?: 'd-m-Y') ?>"></div>
      <div class="col-md-3"><label class="form-label">Base URL</label><input name="base_url" class="form-control" value="<?= e($values['base_url']) ?>"></div>
    </div>
  </div></div>

  <div class="card mb-3"><div class="card-body">
    <h6 class="text-uppercase text-muted small">Workflow</h6>
    <div class="row g-2">
      <div class="col-md-2"><label class="form-label">Job no. prefix</label><input name="job_prefix" class="form-control" value="<?= e($values['job_prefix'] ?: 'JOB') ?>"></div>
      <div class="col-md-2"><label class="form-label">Idle timeout (min)</label><input type="number" name="idle_timeout_minutes" class="form-control" value="<?= e($values['idle_timeout_minutes'] ?: '120') ?>"></div>
      <div class="col-md-2"><label class="form-label">Revision flag at</label><input type="number" name="revision_flag_threshold" class="form-control" value="<?= e($values['revision_flag_threshold'] ?: '3') ?>"></div>
      <div class="col-md-2"><label class="form-label">Proof max MB</label><input type="number" name="proof_max_upload_mb" class="form-control" value="<?= e($values['proof_max_upload_mb'] ?: '15') ?>"></div>
      <div class="col-md-2"><label class="form-label">Upload max MB</label><input type="number" name="upload_max_mb" class="form-control" value="<?= e($values['upload_max_mb'] ?: '15') ?>"></div>
      <div class="col-md-2"><label class="form-label">OTP expiry (min)</label><input type="number" name="otp_expiry_minutes" class="form-control" value="<?= e($values['otp_expiry_minutes'] ?: '10') ?>"></div>
      <div class="col-md-3"><label class="form-label">Balance reminder after (days)</label><input type="number" name="balance_reminder_days" class="form-control" value="<?= e($values['balance_reminder_days'] ?: '7') ?>"></div>
      <div class="col-md-3"><label class="form-label">Proof reminder after (hours)</label><input type="number" name="proof_reminder_hours" class="form-control" value="<?= e($values['proof_reminder_hours'] ?: '24') ?>"></div>
      <div class="col-12 d-flex flex-wrap gap-4 mt-2">
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" name="public_otp_required" value="1" id="por" <?= $values['public_otp_required'] === '1' ? 'checked' : '' ?>>
          <label class="form-check-label" for="por">Require WhatsApp OTP on public orders</label></div>
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" name="public_order_auto_confirm" value="1" id="pac" <?= $values['public_order_auto_confirm'] === '1' ? 'checked' : '' ?>>
          <label class="form-check-label" for="pac">Auto-confirm public orders (skip review)</label></div>
      </div>
    </div>
  </div></div>
  <div class="card mb-3"><div class="card-body">
    <h6 class="text-uppercase text-muted small">Search &amp; sharing</h6>
    <p class="text-muted small">How the public site presents itself to Google and to anyone who
      pastes a link into WhatsApp.</p>
    <div class="row g-2">
      <div class="col-md-3"><label class="form-label" for="s_lang">Page language</label>
        <input id="s_lang" name="site_lang" class="form-control" value="<?= e($values['site_lang'] ?: 'gu') ?>" placeholder="gu">
        <div class="form-text">Two letters: <code>gu</code>, <code>hi</code> or <code>en</code>.</div></div>
      <div class="col-md-3"><label class="form-label" for="s_locale">Locale</label>
        <input id="s_locale" name="site_locale" class="form-control" value="<?= e($values['site_locale'] ?: 'gu_IN') ?>" placeholder="gu_IN"></div>
      <div class="col-md-6"><label class="form-label" for="s_suffix">Title suffix</label>
        <input id="s_suffix" name="seo_title_suffix" class="form-control" value="<?= e($values['seo_title_suffix']) ?>"
               placeholder="<?= e($values['business_name'] ?: 'Krishna Print') ?>, Rajkot">
        <div class="form-text">Added after every page title. Putting the city here helps local searches.</div></div>

      <div class="col-12"><label class="form-label" for="s_desc">Default description</label>
        <textarea id="s_desc" name="seo_default_description" class="form-control" rows="2" maxlength="160"
                  placeholder="What the shop does, in one sentence — this is the grey line under your name on Google."><?= e($values['seo_default_description']) ?></textarea>
        <div class="form-text">Up to 160 characters. Used on any page that has nothing more specific to say.</div></div>

      <div class="col-md-4"><label class="form-label" for="s_hours">Opening hours</label>
        <input id="s_hours" name="business_hours" class="form-control" value="<?= e($values['business_hours']) ?>" placeholder="Mo-Sa 09:00-20:00">
        <div class="form-text">Schema format. This is what puts your hours in a Google local result.</div></div>
      <div class="col-md-4"><label class="form-label" for="s_fb">Facebook page</label>
        <input id="s_fb" name="social_facebook" type="url" class="form-control" value="<?= e($values['social_facebook']) ?>" placeholder="https://facebook.com/…"></div>
      <div class="col-md-4"><label class="form-label" for="s_ig">Instagram</label>
        <input id="s_ig" name="social_instagram" type="url" class="form-control" value="<?= e($values['social_instagram']) ?>" placeholder="https://instagram.com/…"></div>

      <div class="col-md-6"><label class="form-label" for="s_og">Share image
        <?= $values['business_og_image'] ? '<a target="_blank" href="' . e(upload_url($values['business_og_image'])) . '">(current)</a>' : '' ?></label>
        <input id="s_og" type="file" name="business_og_image" class="form-control" accept="image/*">
        <div class="form-text">Shown when someone pastes your link into WhatsApp. Make it 1200&times;630 pixels.
          Leave empty to use the one that came with the system.</div></div>

      <div class="col-md-3"><label class="form-label" for="s_ga4">Google Analytics ID</label>
        <input id="s_ga4" name="ga4_measurement_id" class="form-control" value="<?= e($values['ga4_measurement_id']) ?>" placeholder="G-XXXXXXXXXX">
        <div class="form-text">From Analytics &rarr; Admin &rarr; Data streams. Leave empty for no tracking at all.</div></div>
      <div class="col-md-3"><label class="form-label" for="s_gsc">Search Console code</label>
        <input id="s_gsc" name="search_console_token" class="form-control" value="<?= e($values['search_console_token']) ?>" placeholder="verification content value">
        <div class="form-text">Choose the <em>HTML tag</em> method and paste only the long <code>content</code> value.</div></div>

      <div class="col-12 d-flex flex-wrap gap-4 mt-2">
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" name="seo_indexable" value="1" id="s_index" <?= $values['seo_indexable'] !== '0' ? 'checked' : '' ?>>
          <label class="form-check-label" for="s_index">Allow Google to list this site</label>
          <div class="form-text">Turn this off while you are still setting up. It changes both the page tags
            and robots.txt together.</div></div>
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" name="cookie_banner_enabled" value="1" id="s_cookie" <?= $values['cookie_banner_enabled'] !== '0' ? 'checked' : '' ?>>
          <label class="form-check-label" for="s_cookie">Ask visitors before using Analytics</label>
          <div class="form-text">Required by law in many places. With this off, Analytics only runs for
            visitors who have already agreed.</div></div>
      </div>
    </div>
  </div></div>

  <div class="card mb-3"><div class="card-body">
    <h6 class="text-uppercase text-muted small">Spam protection</h6>
    <p class="text-muted small">The hidden trap field and the timer below are always on and need no setup.
      A robot check is extra, for a site that starts getting junk orders.</p>
    <div class="row g-2">
      <div class="col-md-3"><label class="form-label" for="s_cap">Robot check</label>
        <select id="s_cap" name="captcha_provider" class="form-select">
          <?php foreach (['none' => 'None (trap field only)', 'turnstile' => 'Cloudflare Turnstile', 'recaptcha' => 'Google reCAPTCHA v3'] as $k => $label): ?>
            <option value="<?= e($k) ?>" <?= $values['captcha_provider'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="form-text">Turnstile is free and shows nothing to the customer.</div></div>
      <div class="col-md-4"><label class="form-label" for="s_capsite">Site key</label>
        <input id="s_capsite" name="captcha_site_key" class="form-control" value="<?= e($values['captcha_site_key']) ?>">
        <div class="form-text">Public — it appears in the page source, which is normal.</div></div>
      <div class="col-md-4"><label class="form-label" for="s_capsecret">Secret key</label>
        <input id="s_capsecret" type="password" name="captcha_secret_key" class="form-control" autocomplete="new-password"
               placeholder="<?= $values['captcha_secret_set'] ? '•••••••• saved — leave blank to keep it' : 'paste the secret key' ?>">
        <div class="form-text">Stored encrypted and never shown again.
          <?php if ($values['captcha_secret_set']): ?>
            <label class="ms-1"><input type="checkbox" name="captcha_secret_clear" value="1"> remove it</label>
          <?php endif; ?></div></div>
      <div class="col-md-1"><label class="form-label" for="s_mins">Min sec</label>
        <input id="s_mins" type="number" min="0" max="30" name="form_min_seconds" class="form-control"
               value="<?= e($values['form_min_seconds'] !== '' ? $values['form_min_seconds'] : '2') ?>">
        <div class="form-text">A form sent faster than this came from a script.</div></div>
    </div>
  </div></div>

  <div class="sticky-actions"><button class="btn btn-primary">Save Settings</button></div>
</form>

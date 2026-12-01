<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Acl;
use App\Core\Logger;
use App\Core\Settings;
use App\Core\Uploader;

class SettingsController extends Controller
{
    private const GENERAL_KEYS = [
        'business_name', 'business_tagline', 'business_address', 'business_city', 'business_state',
        'business_pincode', 'business_phone', 'business_whatsapp', 'business_email', 'business_gstin',
        'currency_symbol', 'timezone', 'date_format', 'brand_color', 'default_gst_percent',
    ];

    private const APP_KEYS = [
        'base_url', 'job_prefix', 'idle_timeout_minutes', 'revision_flag_threshold',
        'proof_max_upload_mb', 'upload_max_mb', 'public_order_auto_confirm', 'public_otp_required',
        'otp_expiry_minutes', 'balance_reminder_days', 'proof_reminder_hours', 'feedback_stale_hours',
    ];

    /** How the public site presents itself to Google and to a shared link. */
    private const SEO_KEYS = [
        'site_lang', 'site_locale', 'seo_title_suffix', 'seo_default_description',
        'ga4_measurement_id', 'search_console_token', 'business_hours',
        'social_facebook', 'social_instagram',
    ];

    /** Toggles live outside SEO_KEYS: an unticked checkbox sends no key at all. */
    private const SEO_TOGGLES = ['seo_indexable', 'cookie_banner_enabled'];

    private const SECURITY_KEYS = ['captcha_provider', 'captcha_site_key', 'form_min_seconds'];

    public function index(): void
    {
        Acl::require('settings.manage');
        $values = [];
        $all = array_merge(
            self::GENERAL_KEYS,
            self::APP_KEYS,
            self::SEO_KEYS,
            self::SEO_TOGGLES,
            self::SECURITY_KEYS,
            ['business_logo', 'business_favicon', 'login_image', 'business_og_image']
        );
        foreach ($all as $key) {
            $values[$key] = (string)Settings::get($key, '');
        }
        // The secret key is never sent to the browser — only whether one has been saved.
        $values['captcha_secret_set'] = trim((string)Settings::get('captcha_secret_key', '')) !== '' ? '1' : '';
        $this->render('settings/index', compact('values'));
    }

    public function save(): void
    {
        Acl::require('settings.manage');
        foreach (self::GENERAL_KEYS as $key) {
            if (isset($_POST[$key])) {
                Settings::set($key, trim((string)$_POST[$key]), 'general');
            }
        }
        foreach (self::APP_KEYS as $key) {
            if (isset($_POST[$key])) {
                Settings::set($key, trim((string)$_POST[$key]), 'app');
            }
        }
        // Checkbox toggles come as missing keys when unticked
        foreach (['public_order_auto_confirm', 'public_otp_required'] as $toggle) {
            Settings::set($toggle, !empty($_POST[$toggle]) ? '1' : '0', 'app');
        }
        foreach (self::SEO_KEYS as $key) {
            if (isset($_POST[$key])) {
                Settings::set($key, trim((string)$_POST[$key]), 'seo');
            }
        }
        foreach (self::SEO_TOGGLES as $toggle) {
            Settings::set($toggle, !empty($_POST[$toggle]) ? '1' : '0', 'seo');
        }
        foreach (self::SECURITY_KEYS as $key) {
            if (isset($_POST[$key])) {
                Settings::set($key, trim((string)$_POST[$key]), 'security');
            }
        }
        // The secret key is stored encrypted and is never shown again. An empty box means
        // "leave it alone", so a shop can save the rest of this page without retyping it.
        if (trim((string)($_POST['captcha_secret_key'] ?? '')) !== '') {
            Settings::set('captcha_secret_key', trim((string)$_POST['captcha_secret_key']), 'security', true);
        }
        if (!empty($_POST['captcha_secret_clear'])) {
            Settings::set('captcha_secret_key', '', 'security', true);
        }
        if (!empty($_FILES['business_og_image']['name'])) {
            // 1200x630 is what every chat app and social site crops to.
            $stored = Uploader::store($_FILES['business_og_image'], 'logos', Uploader::IMAGES, 5);
            if ($stored['ok']) {
                Settings::set('business_og_image', Uploader::optimize($stored['path'], 1200), 'seo');
            }
        }
        if (!empty($_FILES['business_logo']['name'])) {
            $stored = Uploader::store($_FILES['business_logo'], 'logos', Uploader::IMAGES, 5);
            if ($stored['ok']) {
                Settings::set('business_logo', Uploader::optimize($stored['path'], 480), 'general');
            }
        }
        if (!empty($_FILES['business_favicon']['name'])) {
            $stored = Uploader::store($_FILES['business_favicon'], 'logos', array_merge(Uploader::IMAGES, ['ico']), 2);
            if ($stored['ok']) {
                Settings::set('business_favicon', $stored['path'], 'general');
            }
        }
        if (!empty($_FILES['login_image']['name'])) {
            $stored = Uploader::store($_FILES['login_image'], 'logos', Uploader::IMAGES, 8);
            if ($stored['ok']) {
                Settings::set('login_image', Uploader::optimize($stored['path'], 1400), 'general');
            }
        }
        Logger::activity('settings', 'save', null, null, 'Business/app settings updated');
        flash('success', 'Settings saved.');
        redirect(admin_url('settings'));
    }
}

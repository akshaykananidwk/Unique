<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Core\Analytics;
use App\Core\DB;
use App\Core\Seo;
use App\Core\Settings;
use App\Core\View;

/**
 * The pages a site needs before it can be launched: the two legal ones, the machine-
 * readable ones, and the consent endpoint behind the cookie banner.
 */
class PageController
{
    public function privacy(): void
    {
        Seo::set([
            'title' => 'Privacy Policy',
            'description' => 'What ' . Seo::businessName() . ' collects when you order or track a job, '
                . 'why it is kept, how long for, and how to ask for it to be removed.',
        ]);
        Seo::breadcrumbs([
            ['Home', rtrim(base_url(), '/') . '/'],
            ['Privacy Policy', base_url('privacy-policy')],
        ]);
        View::render('public/privacy', ['shop' => $this->shop()], 'layouts/public');
    }

    public function terms(): void
    {
        Seo::set([
            'title' => 'Terms & Conditions',
            'description' => 'The terms ' . Seo::businessName() . ' works to: quotations, artwork '
                . 'approval, payment, delivery, cancellation and what happens if a job goes wrong.',
        ]);
        Seo::breadcrumbs([
            ['Home', rtrim(base_url(), '/') . '/'],
            ['Terms & Conditions', base_url('terms')],
        ]);
        View::render('public/terms', ['shop' => $this->shop()], 'layouts/public');
    }

    /** The visitor's answer to the cookie banner. */
    public function consent(): void
    {
        \App\Core\Csrf::check();
        Analytics::remember((string)($_POST['choice'] ?? 'declined'));
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== '' || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json')) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'choice' => Analytics::consent()]);
            exit;
        }
        redirect(base_url());
    }

    /**
     * robots.txt, written from what the site actually has.
     *
     * The admin, the cart and anything carrying a one-time token are kept out of the
     * index: a crawler following a tracking link would put a customer's order on Google.
     */
    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        $base = rtrim(base_url(), '/');

        // A shop still setting up turns indexing off in Settings. One switch has to mean
        // the same thing here as it does in the robots meta tag, or Google gets mixed
        // signals and follows whichever it saw last.
        if (!Settings::getBool('seo_indexable', true)) {
            echo "User-agent: *\nDisallow: /\n";
            exit;
        }

        $lines = [
            'User-agent: *',
            'Allow: /',
            '',
            '# Nothing here is useful in a search result, and some of it is private.',
            'Disallow: /admin',
            'Disallow: /install',
            'Disallow: /cart',
            'Disallow: /checkout',
            'Disallow: /order-placed',
            'Disallow: /my-orders',
            'Disallow: /track/',
            'Disallow: /proof/',
            'Disallow: /receipt/',
            'Disallow: /wa-hook/',
            'Disallow: /*?utm_',
            '',
            '# Crawlers that read a whole site for training rather than to send readers.',
            'User-agent: GPTBot',
            'Disallow: /',
            '',
            'Sitemap: ' . $base . '/sitemap.xml',
        ];
        echo implode("\n", $lines) . "\n";
        exit;
    }

    /**
     * sitemap.xml — every page worth indexing, built from the database.
     *
     * Only live, public things go in. A sitemap listing a page that 404s or redirects is
     * worse than no sitemap, because Google stops trusting the rest of it.
     */
    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        $base = rtrim(base_url(), '/');
        $urls = [
            ['loc' => $base . '/', 'changefreq' => 'weekly', 'priority' => '1.0'],
            ['loc' => $base . '/products', 'changefreq' => 'weekly', 'priority' => '0.9'],
            ['loc' => $base . '/track', 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => $base . '/privacy-policy', 'changefreq' => 'yearly', 'priority' => '0.3'],
            ['loc' => $base . '/terms', 'changefreq' => 'yearly', 'priority' => '0.3'],
        ];

        // The public product URL is the item's SKU, lowercased — see ProductController::show.
        // Only items actually shown on the public site belong in a sitemap.
        $items = DB::all(
            'SELECT sku, updated_at FROM `' . tbl('items') . '`
             WHERE is_active = 1 AND show_on_public = 1 AND deleted_at IS NULL
               AND sku IS NOT NULL AND sku <> ""
             ORDER BY updated_at DESC LIMIT 5000'
        );
        foreach ($items as $item) {
            $urls[] = [
                'loc' => $base . '/product/' . rawurlencode(strtolower((string)$item['sku'])),
                'lastmod' => $item['updated_at'] ? date('Y-m-d', strtotime((string)$item['updated_at'])) : null,
                'changefreq' => 'monthly',
                'priority' => '0.8',
            ];
        }

        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
             . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $out .= "  <url>\n    <loc>" . e($u['loc']) . "</loc>\n";
            if (!empty($u['lastmod'])) {
                $out .= '    <lastmod>' . e($u['lastmod']) . "</lastmod>\n";
            }
            $out .= '    <changefreq>' . e($u['changefreq']) . "</changefreq>\n"
                  . '    <priority>' . e($u['priority']) . "</priority>\n  </url>\n";
        }
        $out .= '</urlset>';
        echo $out;
        exit;
    }

    /** The icons and name a phone uses when the site is added to a home screen. */
    public function manifest(): void
    {
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        $name = (string)Settings::get('business_name', 'Krishna Print');
        echo json_encode([
            'name' => $name,
            'short_name' => self::shortName($name),
            'description' => (string)Settings::get('business_tagline', ''),
            'start_url' => rtrim(base_url(), '/') . '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => (string)Settings::get('brand_color', '#0d6efd'),
            'icons' => [
                ['src' => asset_url('img/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => asset_url('img/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => asset_url('img/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * The name under a home-screen icon, which a phone allows about 12 characters for.
     * Cut at a space rather than mid-word: "Krishna Prin" under an icon looks broken.
     */
    private static function shortName(string $name): string
    {
        if (mb_strlen($name) <= 12) {
            return $name;
        }
        $cut = mb_substr($name, 0, 12);
        $space = mb_strrpos($cut, ' ');
        return $space !== false && $space >= 4 ? rtrim(mb_substr($cut, 0, $space)) : $cut;
    }

    /** @return array<string,string> the shop's own details, for the legal pages */
    private function shop(): array
    {
        return [
            'name' => (string)Settings::get('business_name', 'Krishna Print'),
            'address' => trim((string)Settings::get('business_address', '') . ' ' . (string)Settings::get('business_city', '')),
            'phone' => (string)Settings::get('business_phone', ''),
            'email' => (string)Settings::get('business_email', ''),
            'whatsapp' => (string)Settings::get('business_whatsapp', ''),
            'gstin' => (string)Settings::get('business_gstin', ''),
        ];
    }
}

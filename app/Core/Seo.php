<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Everything that goes in a public page's <head>, decided in one place.
 *
 * Scattering meta tags through the views is how a site ends up with three pages sharing
 * one description and none of them having a canonical. A view says what it is about:
 *
 *     Seo::set(['title' => 'Flex Banner Printing', 'description' => '…']);
 *     Seo::product($item);          // or one of the helpers below
 *
 * and the layout prints the whole head from that — title, description, canonical, robots,
 * Open Graph, Twitter and the JSON-LD Google reads. Anything not set falls back to the
 * shop's own details from Settings, so a page can never go out with nothing.
 */
class Seo
{
    private static array $meta = [];
    private static array $schemas = [];

    /** @param array<string,mixed> $values title, description, image, canonical, type, noindex */
    public static function set(array $values): void
    {
        self::$meta = array_merge(self::$meta, array_filter($values, fn($v) => $v !== null && $v !== ''));
        if (array_key_exists('noindex', $values)) {
            self::$meta['noindex'] = (bool)$values['noindex'];
        }
    }

    /** Add a JSON-LD block. Several may be added; each is printed as its own script. */
    public static function schema(array $data): void
    {
        self::$schemas[] = $data;
    }

    public static function businessName(): string
    {
        return (string)Settings::get('business_name', 'Krishna Print');
    }

    /** The address of the page being looked at, without the query string. */
    private static function currentUrl(): string
    {
        $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        return rtrim(base_url(), '/') . $path;
    }

    private static function defaultImage(): string
    {
        $og = (string)Settings::get('business_og_image', '');
        if ($og !== '') {
            return upload_url($og);
        }
        $logo = (string)Settings::get('business_logo', '');
        if ($logo !== '') {
            return upload_url($logo);
        }
        // Shipped with the app so a share preview is never blank on a fresh install.
        return self::shippedImage();
    }

    private static function shippedImage(): string
    {
        return rtrim(base_url(), '/') . '/assets/img/og-default.png';
    }

    /** The whole <head> block. Called once, by the public layout. */
    public static function render(): string
    {
        $name = self::businessName();
        $title = (string)(self::$meta['title'] ?? '');
        // A suffix the shop can set — "Rajkot", say — so every tab says where it is.
        $suffix = trim((string)Settings::get('seo_title_suffix', '')) ?: $name;
        $fullTitle = $title !== '' ? $title . ' | ' . $suffix : $name;
        $desc = (string)(self::$meta['description']
            ?? Settings::get('seo_default_description', '')
            ?? '');
        if ($desc === '') {
            $desc = (string)Settings::get('business_tagline', '');
        }
        if ($desc === '') {
            $desc = $name . ' — printing, signage and design work. Order online or on WhatsApp.';
        }
        $desc = trim(mb_substr(strip_tags($desc), 0, 160));
        $canonical = (string)(self::$meta['canonical'] ?? self::currentUrl());
        $image = (string)(self::$meta['image'] ?? self::defaultImage());
        $type = (string)(self::$meta['type'] ?? 'website');
        // A page can ask not to be indexed; so can the whole site, which is what a shop
        // still setting up wants — one switch, rather than remembering to undo robots.txt.
        $noindex = !empty(self::$meta['noindex']) || !Settings::getBool('seo_indexable', true);
        $locale = (string)Settings::get('site_locale', 'gu_IN');

        $out = [];
        $out[] = '<title>' . e($fullTitle) . '</title>';
        $out[] = '<meta name="description" content="' . e($desc) . '">';
        $out[] = '<link rel="canonical" href="' . e($canonical) . '">';
        $out[] = $noindex
            ? '<meta name="robots" content="noindex, nofollow">'
            // max-image-preview:large is what lets a page show a big picture in Discover.
            : '<meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">';

        $out[] = '<meta property="og:type" content="' . e($type) . '">';
        $out[] = '<meta property="og:site_name" content="' . e($name) . '">';
        $out[] = '<meta property="og:title" content="' . e($fullTitle) . '">';
        $out[] = '<meta property="og:description" content="' . e($desc) . '">';
        $out[] = '<meta property="og:url" content="' . e($canonical) . '">';
        $out[] = '<meta property="og:locale" content="' . e($locale) . '">';
        $out[] = '<meta property="og:image" content="' . e($image) . '">';
        if ($image === self::shippedImage()) {
            // Only the image we ship has a size we can promise. Declaring 1200x630 for a
            // logo the shop uploaded would make WhatsApp crop it to nothing.
            $out[] = '<meta property="og:image:width" content="1200">';
            $out[] = '<meta property="og:image:height" content="630">';
        }
        $out[] = '<meta property="og:image:alt" content="' . e($fullTitle) . '">';

        $out[] = '<meta name="twitter:card" content="summary_large_image">';
        $out[] = '<meta name="twitter:title" content="' . e($fullTitle) . '">';
        $out[] = '<meta name="twitter:description" content="' . e($desc) . '">';
        $out[] = '<meta name="twitter:image" content="' . e($image) . '">';

        foreach (self::allSchemas() as $schema) {
            // JSON_UNESCAPED_SLASHES keeps URLs readable; HEX_TAG stops a stray </script>
            // in shop data from closing the block early.
            $out[] = '<script type="application/ld+json">'
                . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)
                . '</script>';
        }
        return implode("\n", $out);
    }

    /** The page's own schemas, plus the shop itself on every page. */
    private static function allSchemas(): array
    {
        return array_merge([self::localBusiness()], self::$schemas);
    }

    /**
     * The shop as Google understands it. This is what puts the address, phone and hours
     * in a local result, which for a print shop is most of the traffic worth having.
     */
    public static function localBusiness(): array
    {
        $name = self::businessName();
        $phone = (string)Settings::get('business_phone', '');
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $name,
            'url' => rtrim(base_url(), '/') . '/',
            'image' => self::defaultImage(),
        ];
        if ($phone !== '') {
            $data['telephone'] = $phone;
        }
        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => (string)Settings::get('business_address', ''),
            'addressLocality' => (string)Settings::get('business_city', ''),
            'postalCode' => (string)Settings::get('business_pincode', ''),
            'addressRegion' => (string)Settings::get('business_state', 'Gujarat'),
            'addressCountry' => 'IN',
        ]);
        if (count($address) > 1) {
            $data['address'] = $address;
        }
        $hours = (string)Settings::get('business_hours', '');
        if ($hours !== '') {
            $data['openingHours'] = $hours;
        }
        return $data;
    }

    // ----------------------------------------------------------------- page helpers

    /** A product page: its own title, description and Product schema. */
    public static function product(array $item, string $image = ''): void
    {
        $name = (string)($item['name'] ?? '');
        $desc = trim(strip_tags((string)($item['description'] ?? '')));
        if ($desc === '') {
            $desc = $name . ' — printing and delivery from ' . self::businessName()
                . '. Ask for a rate or order online.';
        }
        self::set([
            'title' => $name,
            'description' => $desc,
            'type' => 'product',
            'image' => $image ?: null,
        ]);
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $name,
            'description' => mb_substr($desc, 0, 300),
        ];
        if ($image !== '') {
            $schema['image'] = $image;
        }
        if (!empty($item['base_price'])) {
            $schema['offers'] = [
                '@type' => 'Offer',
                'price' => (string)round((float)$item['base_price'], 2),
                'priceCurrency' => 'INR',
                'availability' => 'https://schema.org/InStock',
                'url' => self::currentUrl(),
                'seller' => ['@type' => 'Organization', 'name' => self::businessName()],
            ];
        }
        self::schema($schema);
    }

    /**
     * The trail at the top of a page, as a list Google can read.
     * @param array<int,array{0:string,1:string}> $crumbs [label, url] pairs
     */
    public static function breadcrumbs(array $crumbs): void
    {
        if (count($crumbs) < 2) {
            return;
        }
        $items = [];
        foreach (array_values($crumbs) as $i => [$label, $url]) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $label,
                'item' => $url,
            ];
        }
        self::schema([
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ]);
    }

    /** Questions and answers, which Google shows opened out under the result. */
    public static function faq(array $pairs): void
    {
        if (!$pairs) {
            return;
        }
        $items = [];
        foreach ($pairs as $q => $a) {
            $items[] = [
                '@type' => 'Question',
                'name' => $q,
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a],
            ];
        }
        self::schema([
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $items,
        ]);
    }
}

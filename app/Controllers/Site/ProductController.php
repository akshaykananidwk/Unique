<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Core\DB;
use App\Core\Seo;
use App\Core\Settings;
use App\Core\View;

class ProductController
{
    public function index(): void
    {
        $categories = DB::all(
            'SELECT * FROM `' . tbl('categories') . '` WHERE is_active = 1 AND show_on_public = 1 ORDER BY sort_order'
        );
        foreach ($categories as &$category) {
            $category['items'] = DB::all(
                'SELECT * FROM `' . tbl('items') . '` WHERE category_id = ? AND is_active = 1 AND show_on_public = 1
                 AND deleted_at IS NULL ORDER BY sort_order, name',
                [(int)$category['id']]
            );
        }
        unset($category);
        // Drop categories with nothing public in them (e.g. items still waiting to be priced).
        $categories = array_values(array_filter($categories, fn($c) => count($c['items']) > 0));

        $names = array_slice(array_column($categories, 'name'), 0, 6);
        $city = (string)Settings::get('business_city', '');
        Seo::set([
            'title' => 'Printing Rates & Products',
            'description' => 'Rates for ' . ($names ? strtolower(implode(', ', $names)) : 'our printing work')
                . ($city !== '' ? ' in ' . $city : '') . '. Choose a size and quantity to see the price.',
        ]);
        Seo::breadcrumbs([
            ['Home', rtrim(base_url(), '/') . '/'],
            ['Products', base_url('products')],
        ]);
        View::render('public/products', compact('categories'), 'layouts/public');
    }

    public function show(string $slug): void
    {
        // Slug here is the item SKU (lowercased) for a stable public URL
        $item = DB::get(
            'SELECT i.*, c.name AS category_name FROM `' . tbl('items') . '` i
             JOIN `' . tbl('categories') . '` c ON c.id = i.category_id
             WHERE LOWER(i.sku) = LOWER(?) AND i.is_active = 1 AND i.show_on_public = 1 AND i.deleted_at IS NULL',
            [$slug]
        );
        if (!$item) {
            abort(404, 'Product not found.');
        }
        $options = DB::all(
            'SELECT * FROM `' . tbl('item_options') . '` WHERE item_id = ? ORDER BY sort_order, id',
            [(int)$item['id']]
        );
        foreach ($options as &$option) {
            $option['values'] = DB::all(
                'SELECT * FROM `' . tbl('item_option_values') . '` WHERE option_id = ? ORDER BY sort_order, id',
                [(int)$option['id']]
            );
        }
        unset($option);
        $slabs = DB::all('SELECT * FROM `' . tbl('price_slabs') . '` WHERE item_id = ? ORDER BY min_qty', [(int)$item['id']]);

        $image = !empty($item['image']) ? upload_url((string)$item['image']) : '';
        // The short description is written to be read on its own, which is exactly what a
        // search result needs; the long one is for the page. Copy, so the view still gets
        // the item as it came from the database.
        $forSeo = $item;
        $forSeo['description'] = (string)($item['short_description'] ?: $item['description']);
        Seo::product($forSeo, $image);
        Seo::breadcrumbs([
            ['Home', rtrim(base_url(), '/') . '/'],
            ['Products', base_url('products')],
            [(string)$item['category_name'], base_url('products')],
            [(string)$item['name'], base_url('product/' . strtolower((string)$item['sku']))],
        ]);
        View::render('public/product', compact('item', 'options', 'slabs'), 'layouts/public');
    }
}

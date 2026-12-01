<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Core\DB;
use App\Core\Seo;
use App\Core\Settings;
use App\Core\View;

class HomeController
{
    public function index(): void
    {
        // Only categories that actually have something to show — never advertise an empty one.
        $categories = DB::all(
            'SELECT c.*, (SELECT COUNT(*) FROM `' . tbl('items') . '` i
                          WHERE i.category_id = c.id AND i.is_active = 1 AND i.show_on_public = 1 AND i.deleted_at IS NULL) AS item_count
             FROM `' . tbl('categories') . '` c WHERE c.is_active = 1 AND c.show_on_public = 1
             HAVING item_count > 0 ORDER BY c.sort_order LIMIT 8'
        );
        $items = DB::all(
            'SELECT i.*, c.slug AS category_slug FROM `' . tbl('items') . '` i
             JOIN `' . tbl('categories') . '` c ON c.id = i.category_id
             WHERE i.is_active = 1 AND i.show_on_public = 1 AND i.deleted_at IS NULL
             ORDER BY i.sort_order LIMIT 8'
        );
        // The home page keeps the shop's name as its title — Google shows a home page
        // under the business name, and "Home | Krishna Print" wastes the one line it gets.
        $city = (string)Settings::get('business_city', '');
        Seo::set([
            'description' => trim(Seo::businessName() . ' — ' . ($city !== '' ? $city . '. ' : '')
                . 'Visiting cards, flex banners, stickers, boards and large-format printing. '
                . 'Send your design on WhatsApp, approve the proof, collect the job.'),
        ]);
        // The five things customers actually ask on the phone. Answering them here is
        // what gets the shop into the question boxes on a search result.
        Seo::faq([
            'How do I place an order?' => 'Choose what you need on this site, or send your '
                . 'design to us on WhatsApp. We send you a rate and a proof before anything '
                . 'is printed.',
            'How long does a job take?' => 'Most small jobs are ready the same day or the '
                . 'next working day, counted from the moment you approve the proof. Large '
                . 'runs and boards take longer; we tell you the date when we take the order.',
            'What file should I send?' => 'A print-ready PDF, CDR, AI or a high-resolution '
                . 'JPG. If you only have a rough idea, we can design it for you for a '
                . 'separate charge.',
            'Can I see a proof before printing?' => 'Yes. Nothing goes on the machine until '
                . 'you have seen and approved the proof.',
            'How do I pay?' => 'Cash, UPI, cheque or bank transfer. An advance is usually '
                . 'taken when the order is confirmed and the balance before delivery.',
        ]);
        View::render('public/home', compact('categories', 'items'), 'layouts/public');
    }
}

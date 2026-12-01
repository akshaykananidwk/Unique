<?php
declare(strict_types=1);

define('BASE_PATH', __DIR__);
require __DIR__ . '/app/bootstrap.php';

if (!is_installed()) {
    exit; // bootstrap already redirected to /install
}

use App\Core\Router;

if (maintenance_active()) {
    http_response_code(503);
    include BASE_PATH . '/app/Views/errors/maintenance.php';
    exit;
}

start_session();

// Send any queued WhatsApp messages right after this response — no cron needed
App\Core\Whatsapp::registerAutoFlush();

$router = new Router('App\\Controllers\\Site\\');

$router->get('/', 'HomeController@index');
$router->get('/products', 'ProductController@index');
$router->get('/product/{slug}', 'ProductController@show');

$router->post('/cart/add', 'CartController@add');
$router->get('/cart', 'CartController@index');
$router->post('/cart/remove', 'CartController@remove');

$router->get('/checkout', 'CheckoutController@form');
$router->post('/checkout', 'CheckoutController@submit');
$router->post('/checkout/verify-otp', 'CheckoutController@verifyOtp');
$router->post('/checkout/resend-otp', 'CheckoutController@resendOtp');
$router->get('/order-placed/{token}', 'CheckoutController@placed');

// Where the WhatsApp API posts replies. The secret in the path is the only guard, so it
// is compared with hash_equals and never logged.
$router->post('/wa-hook/{secret}', 'WebhookController@whatsapp');

$router->get('/track', 'TrackController@form');
$router->post('/track', 'TrackController@lookup');

$router->get('/my-orders', 'TrackController@myOrdersForm');
$router->post('/my-orders', 'TrackController@myOrders');
$router->post('/my-orders/verify', 'TrackController@verifyMyOrders');
$router->get('/my-orders/exit', 'TrackController@exitMyOrders');

$router->get('/track/{token}', 'TrackController@byToken');

$router->get('/proof/{token}', 'ProofController@show');
$router->post('/proof/{token}/approve', 'ProofController@approve');
$router->post('/proof/{token}/change', 'ProofController@change');
$router->get('/proof/{token}/file/{version}', 'ProofController@file');

$router->get('/receipt/{token}/{paymentId}', 'TrackController@receipt');

// The pages a launch needs: the two legal ones, the machine-readable ones, and the
// endpoint the cookie banner posts the visitor's answer to.
$router->get('/privacy-policy', 'PageController@privacy');
$router->get('/terms', 'PageController@terms');
$router->post('/consent', 'PageController@consent');
$router->get('/robots.txt', 'PageController@robots');
$router->get('/sitemap.xml', 'PageController@sitemap');
$router->get('/site.webmanifest', 'PageController@manifest');

$uri = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$scriptDir = rtrim(str_replace('\\', '/', dirname((string)$_SERVER['SCRIPT_NAME'])), '/');
if ($scriptDir !== '' && str_starts_with($uri, $scriptDir)) {
    $uri = substr($uri, strlen($scriptDir)) ?: '/';
}
$router->dispatch($uri);

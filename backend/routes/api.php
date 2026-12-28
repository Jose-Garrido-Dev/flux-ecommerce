<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\Storefront\V1\AssistantController;
use App\Http\Controllers\Api\Storefront\V1\AuthController;
use App\Http\Controllers\Api\Storefront\V1\BlogController;
use App\Http\Controllers\Api\Storefront\V1\CartController;
use App\Http\Controllers\Api\Storefront\V1\CatalogController;
use App\Http\Controllers\Api\Storefront\V1\CheckoutController;
use App\Http\Controllers\Api\Storefront\V1\ContentController;
use App\Http\Controllers\Api\Storefront\V1\GeoController;
use App\Http\Controllers\Api\Storefront\V1\MeController;
use App\Http\Controllers\Api\Storefront\V1\NewsletterController;
use App\Http\Controllers\Api\Storefront\V1\OrderTrackingController;
use App\Http\Controllers\Api\Storefront\V1\SeoController;
use App\Http\Controllers\Api\Storefront\V1\ShipmentTrackingController;
use App\Http\Controllers\Api\Storefront\V1\StoreController;
use App\Http\Controllers\Webhooks\PaymentReturnController;
use App\Http\Middleware\AuthenticateCustomer;
use Illuminate\Support\Facades\Route;

Route::get('/health', [HealthController::class, 'live']);
Route::get('/health/ready', [HealthController::class, 'ready']);

// Regreso del cliente desde la pasarela de pago (la pasarela lo envía por GET o POST, sin CSRF ni sesión)
Route::match(['get', 'post'], '/pagos/{gateway}/retorno', PaymentReturnController::class)
    ->where('gateway', '[a-z_]+')->middleware('throttle:60,1')->name('payments.return');

// API pública para el storefront Next.js (contrato: packages/api-contract/openapi.yaml)
Route::prefix('storefront/v1')->middleware('throttle:storefront')->group(function () {
    Route::get('/store', [StoreController::class, 'show']);
    Route::get('/home', [CatalogController::class, 'home']);
    Route::get('/menus', [ContentController::class, 'menus']);
    Route::get('/pages/{slug}', [ContentController::class, 'page'])->where('slug', '[a-z0-9-]{1,160}');
    Route::get('/preview/{token}', [ContentController::class, 'preview'])->where('token', '[A-Za-z0-9_.-]{20,400}')->middleware('throttle:30,1');

    // Blog y SEO (Fase 10)
    Route::get('/blog/posts', [BlogController::class, 'index']);
    Route::get('/blog/posts/{slug}', [BlogController::class, 'show'])->where('slug', '[a-z0-9-]{1,160}');
    Route::get('/seo/sitemap', [SeoController::class, 'sitemap']);
    Route::get('/seo/redirects', [SeoController::class, 'redirects']);
    Route::post('/seo/redirects/hit', [SeoController::class, 'hit'])->middleware('throttle:120,1');

    // Newsletter con doble opt-in (Fase 10)
    Route::post('/newsletter', [NewsletterController::class, 'subscribe'])->middleware('throttle:5,1');
    Route::post('/newsletter/confirm', [NewsletterController::class, 'confirm'])->middleware('throttle:20,1');
    Route::post('/newsletter/unsubscribe', [NewsletterController::class, 'unsubscribe'])->middleware('throttle:20,1');
    Route::post('/newsletter/baja/{token}', [NewsletterController::class, 'oneClick'])->where('token', '[A-Za-z0-9_.-]{10,400}')->middleware('throttle:60,1');
    Route::get('/newsletter/clic/{token}', [NewsletterController::class, 'click'])->where('token', '[0-9]+\.[A-Za-z0-9_-]{20,100}')->middleware('throttle:120,1');

    Route::prefix('catalog')->group(function () {
        Route::get('/products', [CatalogController::class, 'products']);
        Route::get('/products/{slug}', [CatalogController::class, 'product']);
        Route::get('/categories', [CatalogController::class, 'categories']);
        Route::get('/categories/{slug}', [CatalogController::class, 'category']);
        Route::get('/brands', [CatalogController::class, 'brands']);
        Route::get('/brands/{slug}', [CatalogController::class, 'brand']);
    });

    Route::get('/geo/regions', [GeoController::class, 'regions']);

    // Asistente de compradores (Fase 12). Sus límites van por IP real del comprador y por conversación (ShoppingAssistant)
    Route::get('/assistant', [AssistantController::class, 'show']);
    Route::post('/assistant/messages', [AssistantController::class, 'message']);

    // Carrito: el navegador solo envía SKU y cantidad (el token va en X-Cart-Token)
    Route::get('/cart', [CartController::class, 'show']);
    Route::post('/cart/items', [CartController::class, 'add']);
    Route::patch('/cart/items/{sku}', [CartController::class, 'update']);
    Route::delete('/cart/items/{sku}', [CartController::class, 'remove']);
    Route::post('/cart/coupon', [CartController::class, 'applyCoupon'])->middleware('throttle:10,1');
    Route::delete('/cart/coupon', [CartController::class, 'removeCoupon']);

    Route::get('/checkout/options', [CheckoutController::class, 'options']);
    Route::post('/checkout', [CheckoutController::class, 'store']);
    Route::get('/orders/{token}', [OrderTrackingController::class, 'show']);
    Route::post('/orders/{token}/pay', [OrderTrackingController::class, 'pay']);
    Route::post('/orders/{token}/cancel', [OrderTrackingController::class, 'cancel'])->middleware('throttle:10,1');
    Route::post('/orders/{token}/returns', [OrderTrackingController::class, 'requestReturn'])->middleware('throttle:10,1');
    Route::post('/orders/{token}/returns/{uuid}/cancel', [OrderTrackingController::class, 'cancelReturn'])->whereUuid('uuid')->middleware('throttle:10,1');
    Route::get('/shipments/{token}', [ShipmentTrackingController::class, 'show']);

    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/forgot-password', [AuthController::class, 'forgot']);
        Route::post('/reset-password', [AuthController::class, 'reset']);
        Route::post('/verify-email', [AuthController::class, 'verify']);
        Route::post('/resend-verification', [AuthController::class, 'resendVerification'])->middleware(AuthenticateCustomer::class);
    });

    Route::prefix('me')->middleware(AuthenticateCustomer::class)->group(function () {
        Route::get('/', [MeController::class, 'show']);
        Route::patch('/', [MeController::class, 'update']);
        Route::put('/password', [MeController::class, 'password']);
        Route::get('/orders', [MeController::class, 'orders']);
        Route::get('/orders/{uuid}', [MeController::class, 'order']);
        Route::post('/orders/{uuid}/cancel', [MeController::class, 'cancelOrder']);
        Route::post('/orders/{uuid}/returns', [MeController::class, 'requestReturn']);
        Route::post('/orders/{uuid}/returns/{returnUuid}/cancel', [MeController::class, 'cancelReturn']);
        Route::get('/addresses', [MeController::class, 'addresses']);
        Route::post('/addresses', [MeController::class, 'storeAddress']);
        Route::patch('/addresses/{id}', [MeController::class, 'updateAddress'])->whereNumber('id');
        Route::delete('/addresses/{id}', [MeController::class, 'destroyAddress'])->whereNumber('id');
    });
});

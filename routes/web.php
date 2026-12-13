<?php

use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\FakePaymentController;
use App\Http\Controllers\Storefront\GuestOrderController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\InquiryController;
use App\Http\Controllers\Storefront\OwnerPreviewController;
use App\Http\Controllers\Storefront\PageController;
use App\Http\Controllers\Storefront\ProductController;
use App\Http\Controllers\Storefront\SitemapController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');
Route::get('/categories/{slug}', [ProductController::class, 'category'])->name('categories.show');
Route::post('/inquiries', [InquiryController::class, 'store'])
    ->middleware('throttle:5,1,inquiries')
    ->name('inquiries.store');
Route::get('/about', [PageController::class, 'about'])->name('about');
Route::get('/delivery-areas', [PageController::class, 'deliveryAreas'])->name('delivery-areas');
Route::get('/contact', [PageController::class, 'contact'])->name('contact');
Route::get('/policies/{slug}', [PageController::class, 'policy'])->name('policies.show');

// Throttle prefixes are per-route on purpose: Laravel's unnamed
// throttle key is domain|ip only, so unprefixed limits would share one
// counter across routes (cart/quote hits could 429 checkout/verify).

// Commerce (guest checkout). Controllers abort 404 unless sales are
// enabled; production sales stay blocked server-side until the gate.
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart', [CartController::class, 'store'])->middleware('throttle:30,1,cart')
    ->name('cart.store');
Route::patch('/cart/{productId}', [CartController::class, 'update'])->whereNumber('productId')->name('cart.update');
Route::delete('/cart/{productId}', [CartController::class, 'destroy'])->whereNumber('productId')->name('cart.destroy');
Route::post('/cart/change-unit', [CartController::class, 'changeUnit'])->name('cart.change-unit');
Route::post('/cart/clear', [CartController::class, 'clear'])->name('cart.clear');
Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout.show');
Route::get('/checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:30,1,checkout-quote')->name('checkout.quote');
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1,checkout')->name('checkout.store');

// Guest order tracking: token via POST only, never in a URL.
Route::get('/orders/track', [GuestOrderController::class, 'trackForm'])->name('orders.track');
Route::post('/orders/track', [GuestOrderController::class, 'verify'])->middleware('throttle:10,1,orders-verify')->name('orders.verify');
Route::post('/orders/recover', [GuestOrderController::class, 'requestRecovery'])->middleware('throttle:5,60,orders-recover')->name('orders.recover');
Route::get('/orders/{reference}', [GuestOrderController::class, 'show'])->name('orders.show');
Route::post('/orders/{reference}/cancel', [GuestOrderController::class, 'cancel'])->middleware('throttle:10,1,orders-cancel')->name('orders.cancel');
Route::post('/orders/{reference}/return', [GuestOrderController::class, 'requestReturn'])->middleware('throttle:10,1,orders-return')->name('orders.return');
Route::get('/orders/{reference}/invoice', [GuestOrderController::class, 'invoice'])->name('orders.invoice');

// Private owner/admin catalog preview (authenticated owner/admin only).
Route::get('/owner-preview/enter', [OwnerPreviewController::class, 'enter'])->name('owner-preview.enter');
Route::post('/owner-preview/exit', [OwnerPreviewController::class, 'exit'])->name('owner-preview.exit');

// Development-only fake payment (hard-blocked in production).
Route::get('/payments/fake/{reference}', [FakePaymentController::class, 'show'])->name('payments.fake.show');
Route::post('/payments/fake/{reference}/callback', [FakePaymentController::class, 'callback'])
    ->middleware('throttle:20,1,fake-payment')->name('payments.fake.callback');

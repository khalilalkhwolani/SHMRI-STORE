<?php

namespace App\Http\Middleware;

use App\Models\Category;
use App\Models\StorePage;
use App\Services\CartService;
use App\Services\OwnerPreview;
use App\Services\StoreSettings;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $settings = app(StoreSettings::class);
        $values = $settings->all();
        $ownerPreview = app(OwnerPreview::class)->isActive($request);

        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'ownerPreview' => $ownerPreview,
            'store' => [
                'name' => $values['store_name'],
                'englishName' => $values['english_name'],
                'legalName' => $values['legal_name'],
                'currency' => $values['currency'],
                'mode' => $values['mode'],
                'salesEnabled' => $settings->salesEnabled(),
                'demoCommerce' => $settings->demoCommerceEnabled(),
                'inquiryEnabled' => $settings->inquiryEnabled(),
                'contact' => [
                    'phone' => $values['contact_phone'],
                    'email' => $values['contact_email'],
                    'address' => $values['contact_address'],
                ],
            ],
            'navCategories' => fn () => Category::query()
                ->visibleForStorefront($ownerPreview)
                ->orderBy('sort_order')
                ->limit(6)
                ->get(['id', 'name', 'slug']),
            'policyPages' => fn () => StorePage::query()
                ->visibleForStorefront()
                ->orderBy('sort_order')->orderBy('title')
                ->get(['id', 'title', 'slug']),
            'cartCount' => fn () => app(CartService::class)->count($request->session()),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}

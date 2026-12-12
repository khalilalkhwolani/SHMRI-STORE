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
            // Main categories only, subcategories nested in `children`
            // (id/name/slug each). The current layout renders the mains
            // and links to their subtree pages; the design layer can
            // expand `children` without another backend change. Empty
            // mains (المنظفات today) are hidden outside owner preview.
            'navCategories' => fn () => Category::storefrontTree($ownerPreview)
                ->take(6)
                ->map(fn (Category $root): array => [
                    'id' => $root->id,
                    'name' => $root->name,
                    'slug' => $root->slug,
                    'products_count' => $root->products_count,
                    'children' => $root->children->map(fn (Category $child): array => [
                        'id' => $child->id,
                        'parent_id' => $child->parent_id,
                        'name' => $child->name,
                        'slug' => $child->slug,
                        'products_count' => $child->products_count,
                    ])->values(),
                ])
                ->values(),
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

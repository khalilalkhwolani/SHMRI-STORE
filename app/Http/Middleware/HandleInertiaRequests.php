<?php

namespace App\Http\Middleware;

use App\Models\Category;
use App\Models\StorePage;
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
        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'store' => [
                'name' => config('store.name'),
                'englishName' => config('store.english_name'),
                'currency' => config('store.currency'),
                'mode' => config('store.mode'),
                'salesEnabled' => (bool) config('store.sales_enabled'),
                'contact' => config('store.contact'),
            ],
            'navCategories' => fn () => Category::query()
                ->active()
                ->orderBy('sort_order')
                ->limit(6)
                ->get(['id', 'name', 'slug']),
            'policyPages' => fn () => StorePage::query()
                ->where('is_published', true)
                ->orderBy('title')
                ->get(['id', 'title', 'slug']),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}

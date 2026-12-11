<?php

namespace App\Http\Middleware;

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
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}

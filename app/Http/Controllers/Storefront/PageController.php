<?php

namespace App\Http\Controllers\Storefront;

use App\Models\StorePage;
use Inertia\Inertia;
use Inertia\Response;

class PageController
{
    public function about(): Response
    {
        return Inertia::render('Content/About');
    }

    public function contact(): Response
    {
        return Inertia::render('Content/Contact');
    }

    public function policy(string $slug): Response
    {
        $page = StorePage::query()->visibleForStorefront()->where('slug', $slug)->firstOrFail();

        return Inertia::render('Content/Policy', ['page' => $page]);
    }
}

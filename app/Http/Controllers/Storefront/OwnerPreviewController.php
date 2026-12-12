<?php

namespace App\Http\Controllers\Storefront;

use App\Services\OwnerPreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OwnerPreviewController
{
    public function enter(Request $request, OwnerPreview $preview): RedirectResponse
    {
        if ($request->user() === null) {
            return redirect('/admin/login');
        }

        abort_unless($preview->isAuthorized($request->user()), 403);

        $preview->enter($request);

        $target = match ($request->query('to')) {
            '/products' => '/products',
            default => '/',
        };

        return redirect($target);
    }

    public function exit(Request $request, OwnerPreview $preview): RedirectResponse
    {
        $preview->exit($request);

        return redirect('/');
    }
}

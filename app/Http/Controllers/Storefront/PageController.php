<?php

namespace App\Http\Controllers\Storefront;

use App\Models\StorePage;
use App\Services\StoreSettings;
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

    /**
     * Delivery areas, derived from the active `delivery_zones` records
     * the merchant manages in the panel (ADR-018) — never hard-coded
     * text that could disagree with the panel. Areas not listed are
     * «قريباً ستكون متاحة»; pickup is always the alternative.
     */
    public function deliveryAreas(StoreSettings $settings): Response
    {
        return Inertia::render('Content/DeliveryAreas', [
            'zones' => $settings->announcedDeliveryZones(),
            'deliveryEnabled' => (bool) $settings->get('delivery_enabled', false),
            'pickupEnabled' => (bool) $settings->get('pickup_enabled', false),
            'freeDeliveryEnabled' => (bool) $settings->get('free_delivery_enabled', false),
            'freeDeliveryThreshold' => $settings->get('free_delivery_threshold'),
        ]);
    }

    public function policy(string $slug): Response
    {
        $page = StorePage::query()->visibleForStorefront()->where('slug', $slug)->firstOrFail();

        return Inertia::render('Content/Policy', ['page' => $page]);
    }
}

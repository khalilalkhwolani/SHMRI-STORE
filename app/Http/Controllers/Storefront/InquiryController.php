<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Requests\StoreInquiryRequest;
use App\Models\Inquiry;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;

class InquiryController
{
    public function store(StoreInquiryRequest $request): RedirectResponse
    {
        $data = $request->validated();
        unset($data['website']);

        if (! empty($data['product_id'])) {
            Product::query()->published()->findOrFail($data['product_id']);
        }

        Inquiry::query()->create($data);

        return back()->with('success', 'وصل استفسارك بنجاح. ستتم مراجعته من قبل المؤسسة.');
    }
}

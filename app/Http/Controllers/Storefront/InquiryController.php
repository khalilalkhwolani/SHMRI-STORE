<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Requests\StoreInquiryRequest;
use App\Models\Inquiry;
use App\Models\Product;
use App\Services\StoreSettings;
use Illuminate\Http\RedirectResponse;

class InquiryController
{
    public function store(StoreInquiryRequest $request): RedirectResponse
    {
        abort_unless(app(StoreSettings::class)->inquiryEnabled(), 403, 'الاستفسارات غير مفعلة في وضع العرض الحالي.');
        $data = $request->validated();
        unset($data['website']);

        $data['is_presentation'] = false;
        if (! empty($data['product_id'])) {
            $product = Product::query()->published()->findOrFail($data['product_id']);
            $data['is_presentation'] = (bool) $product->is_presentation;
        }

        Inquiry::query()->create($data);

        return back()->with('success', 'وصل استفسارك بنجاح. ستتم مراجعته من قبل المؤسسة.');
    }
}

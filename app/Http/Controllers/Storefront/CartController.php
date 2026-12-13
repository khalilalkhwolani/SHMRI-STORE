<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Product;
use App\Services\CartService;
use App\Services\StoreSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CartController
{
    public function __construct(
        private readonly CartService $cart,
        private readonly StoreSettings $settings,
    ) {}

    public function index(Request $request): Response
    {
        // The cart page is always reachable: in inquiry mode it explains
        // that direct sales are not active instead of disappearing (404).
        return Inertia::render('Cart/Index', [
            'cart' => $this->cart->detailed($request->session()),
            'salesEnabled' => $this->settings->salesEnabled(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $this->settings->salesEnabled()) {
            return back()->with('error', 'الشراء المباشر غير مفعّل حاليًا؛ المتجر في وضع الكتالوج والاستفسار. أرسل استفسارك من صفحة المنتج.');
        }
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'sale_unit_id' => ['nullable', 'integer'],
        ]);
        $product = Product::query()->published()->findOrFail($data['product_id']);
        $this->cart->add(
            $request->session(), $product, (int) ($data['quantity'] ?? 1),
            isset($data['sale_unit_id']) ? (int) $data['sale_unit_id'] : null,
        );

        return back()->with('success', 'أُضيف المنتج إلى السلة.');
    }

    public function update(Request $request, int $productId): RedirectResponse
    {
        if (! $this->settings->salesEnabled()) {
            return back()->with('error', 'الشراء المباشر غير مفعّل حاليًا؛ المتجر في وضع الكتالوج والاستفسار. أرسل استفسارك من صفحة المنتج.');
        }
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:0'],
            'sale_unit_id' => ['nullable', 'integer'],
        ]);
        $this->cart->update(
            $request->session(), $productId, (int) $data['quantity'],
            isset($data['sale_unit_id']) ? (int) $data['sale_unit_id'] : null,
        );

        return back()->with('success', 'حُدّثت السلة.');
    }

    public function destroy(Request $request, int $productId): RedirectResponse
    {
        if (! $this->settings->salesEnabled()) {
            return back()->with('error', 'الشراء المباشر غير مفعّل حاليًا؛ المتجر في وضع الكتالوج والاستفسار. أرسل استفسارك من صفحة المنتج.');
        }
        $data = $request->validate(['sale_unit_id' => ['nullable', 'integer']]);
        $this->cart->remove(
            $request->session(), $productId,
            isset($data['sale_unit_id']) ? (int) $data['sale_unit_id'] : null,
        );

        return back()->with('success', 'حُذف المنتج من السلة.');
    }

    public function changeUnit(Request $request): RedirectResponse
    {
        if (! $this->settings->salesEnabled()) {
            return back()->with('error', 'الشراء المباشر غير مفعّل حاليًا؛ المتجر في وضع الكتالوج والاستفسار. أرسل استفسارك من صفحة المنتج.');
        }
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'from_sale_unit_id' => ['nullable', 'integer'],
            'to_sale_unit_id' => ['required', 'integer'],
        ]);
        $this->cart->changeUnit(
            $request->session(), (int) $data['product_id'],
            isset($data['from_sale_unit_id']) ? (int) $data['from_sale_unit_id'] : null,
            (int) $data['to_sale_unit_id'],
        );

        return back()->with('success', 'حُدّثت وحدة البيع في السلة.');
    }

    public function clear(Request $request): RedirectResponse
    {
        if (! $this->settings->salesEnabled()) {
            return back()->with('error', 'الشراء المباشر غير مفعّل حاليًا؛ المتجر في وضع الكتالوج والاستفسار. أرسل استفسارك من صفحة المنتج.');
        }
        $this->cart->clear($request->session());

        return back()->with('success', 'فُرّغت السلة.');
    }
}

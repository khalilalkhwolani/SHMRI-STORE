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
        $this->assertSales();

        return Inertia::render('Cart/Index', [
            'cart' => $this->cart->detailed($request->session()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->assertSales();
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);
        $product = Product::query()->published()->findOrFail($data['product_id']);
        $this->cart->add($request->session(), $product, (int) ($data['quantity'] ?? 1));

        return back()->with('success', 'أُضيف المنتج إلى السلة.');
    }

    public function update(Request $request, int $productId): RedirectResponse
    {
        $this->assertSales();
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0']]);
        $this->cart->update($request->session(), $productId, (int) $data['quantity']);

        return back()->with('success', 'حُدّثت السلة.');
    }

    public function destroy(Request $request, int $productId): RedirectResponse
    {
        $this->assertSales();
        $this->cart->remove($request->session(), $productId);

        return back()->with('success', 'حُذف المنتج من السلة.');
    }

    public function clear(Request $request): RedirectResponse
    {
        $this->assertSales();
        $this->cart->clear($request->session());

        return back()->with('success', 'فُرّغت السلة.');
    }

    private function assertSales(): void
    {
        abort_unless($this->settings->salesEnabled(), 404);
    }
}

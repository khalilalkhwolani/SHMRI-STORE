<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function adjust(Product $product, int $quantityDelta, ?int $userId, string $note): StockMovement
    {
        if ($quantityDelta === 0) {
            throw ValidationException::withMessages(['quantity_delta' => 'يجب أن تكون كمية الحركة أكبر من صفر أو أقل من صفر.']);
        }

        return DB::transaction(function () use ($product, $quantityDelta, $userId, $note): StockMovement {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $newQuantity = $lockedProduct->stock_quantity + $quantityDelta;

            if ($newQuantity < 0) {
                throw ValidationException::withMessages(['quantity_delta' => 'لا يمكن أن يصبح المخزون سالبًا.']);
            }

            $lockedProduct->update(['stock_quantity' => $newQuantity]);

            return StockMovement::query()->create([
                'product_id' => $lockedProduct->id,
                'user_id' => $userId,
                'type' => $quantityDelta > 0 ? 'in' : 'out',
                'quantity_delta' => $quantityDelta,
                'note' => $note,
            ]);
        });
    }
}

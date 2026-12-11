<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /**
     * Adjust on-hand stock atomically: lock the product row, reject a
     * negative balance, record the movement and an audit entry with the
     * actor and reason in the same transaction.
     */
    public function adjust(Product $product, int $quantityDelta, ?int $userId, string $note, ?string $reference = null): StockMovement
    {
        if ($quantityDelta === 0) {
            throw ValidationException::withMessages(['quantity_delta' => 'يجب أن تكون كمية الحركة أكبر من صفر أو أقل من صفر.']);
        }

        $note = trim($note);
        if ($note === '') {
            throw ValidationException::withMessages(['note' => 'سبب حركة المخزون مطلوب.']);
        }

        return DB::transaction(function () use ($product, $quantityDelta, $userId, $note, $reference): StockMovement {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $oldQuantity = $lockedProduct->stock_quantity;
            $newQuantity = $oldQuantity + $quantityDelta;

            if ($newQuantity < 0) {
                throw ValidationException::withMessages(['quantity_delta' => 'لا يمكن أن يصبح المخزون سالبًا.']);
            }

            $lockedProduct->update(['stock_quantity' => $newQuantity]);

            $movement = StockMovement::query()->create([
                'product_id' => $lockedProduct->id,
                'user_id' => $userId,
                'type' => $quantityDelta > 0 ? 'in' : 'out',
                'quantity_delta' => $quantityDelta,
                'reference' => $reference,
                'note' => $note,
            ]);

            app(AuditLogger::class)->log(
                'stock.adjusted',
                $lockedProduct,
                ['stock_quantity' => $oldQuantity],
                [
                    'stock_quantity' => $newQuantity,
                    'quantity_delta' => $quantityDelta,
                    'stock_movement_id' => $movement->id,
                    'note' => $note,
                    'reference' => $reference,
                ],
                $userId !== null ? User::query()->find($userId) : null,
            );

            return $movement;
        });
    }
}

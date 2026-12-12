<?php

namespace App\Services;

use App\Models\Order;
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

            // Manual adjustment may never push on-hand below reserved stock.
            if ($newQuantity < $lockedProduct->reserved_quantity) {
                throw ValidationException::withMessages([
                    'quantity_delta' => 'لا يمكن إنقاص المخزون الفعلي دون الكمية المحجوزة لطلبات قائمة ('.$lockedProduct->reserved_quantity.').',
                ]);
            }

            $lockedProduct->update(['stock_quantity' => $newQuantity]);

            $movement = StockMovement::query()->create([
                'product_id' => $lockedProduct->id,
                'user_id' => $userId,
                'type' => $quantityDelta > 0 ? 'in' : 'out',
                'reserved_delta' => 0,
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

    /**
     * Order stock primitives. Callers (OrderService/CheckoutService) own
     * the transaction and must pass product rows already locked with
     * lockForUpdate in ascending id order. Each primitive records its
     * stock_movements row with separate on-hand / reserved effects.
     */
    public function reserveForOrder(Product $lockedProduct, int $quantity, Order $order, ?int $userId = null): void
    {
        if ($quantity < 1 || $lockedProduct->availableQuantity() < $quantity) {
            throw ValidationException::withMessages([
                'stock' => 'الكمية المتاحة من «'.$lockedProduct->name.'» لا تكفي لإتمام الطلب.',
            ]);
        }
        $lockedProduct->update(['reserved_quantity' => $lockedProduct->reserved_quantity + $quantity]);
        $this->recordOrderMovement($lockedProduct, $order, 'reserve', 0, $quantity, $userId, 'حجز مخزون لطلب');
    }

    public function releaseForOrder(Product $lockedProduct, int $quantity, Order $order, ?int $userId = null, string $note = 'تحرير حجز مخزون'): void
    {
        if ($quantity < 1 || $lockedProduct->reserved_quantity < $quantity) {
            throw ValidationException::withMessages(['stock' => 'لا يوجد حجز كافٍ لتحريره لهذا المنتج.']);
        }
        $lockedProduct->update(['reserved_quantity' => $lockedProduct->reserved_quantity - $quantity]);
        $this->recordOrderMovement($lockedProduct, $order, 'release', 0, -$quantity, $userId, $note);
    }

    /** Goods leave: on-hand and reserved both decrease, exactly once. */
    public function issueForOrder(Product $lockedProduct, int $quantity, Order $order, ?int $userId = null): void
    {
        if ($quantity < 1 || $lockedProduct->reserved_quantity < $quantity || $lockedProduct->stock_quantity < $quantity) {
            throw ValidationException::withMessages(['stock' => 'لا يمكن صرف مخزون غير محجوز أو غير متوفر.']);
        }
        $lockedProduct->update([
            'stock_quantity' => $lockedProduct->stock_quantity - $quantity,
            'reserved_quantity' => $lockedProduct->reserved_quantity - $quantity,
        ]);
        $this->recordOrderMovement($lockedProduct, $order, 'issue', -$quantity, -$quantity, $userId, 'صرف مخزون عند خروج البضاعة');
    }

    /** Sound returned goods received back into sellable on-hand stock. */
    public function returnForOrder(Product $lockedProduct, int $quantity, Order $order, ?int $userId = null): void
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['stock' => 'كمية إرجاع غير صالحة.']);
        }
        $lockedProduct->update(['stock_quantity' => $lockedProduct->stock_quantity + $quantity]);
        $this->recordOrderMovement($lockedProduct, $order, 'return', $quantity, 0, $userId, 'استلام مرتجع سليم وإعادته للمخزون القابل للبيع');
    }

    /**
     * Damaged returned goods: documented with quantity and condition, but
     * with ZERO on-hand/reserved effect — they never re-enter sellable
     * stock automatically. Disposal/repair is a separate manual decision.
     */
    public function recordDamagedReturn(Product $lockedProduct, int $quantity, Order $order, ?int $userId = null): void
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['stock' => 'كمية مرتجع تالف غير صالحة.']);
        }
        $this->recordOrderMovement(
            $lockedProduct,
            $order,
            'return_damaged',
            0,
            0,
            $userId,
            'استلام مرتجع تالف ('.$quantity.' '.$lockedProduct->unit_label.') — لا يعود للمخزون القابل للبيع',
            damagedQuantity: $quantity,
        );
    }

    private function recordOrderMovement(Product $product, Order $order, string $type, int $onHandDelta, int $reservedDelta, ?int $userId, string $note, int $damagedQuantity = 0): void
    {
        StockMovement::query()->create([
            'product_id' => $product->id,
            'user_id' => $userId,
            'order_id' => $order->id,
            'type' => $type,
            'quantity_delta' => $onHandDelta,
            'reserved_delta' => $reservedDelta,
            'damaged_quantity' => $damagedQuantity,
            'reference' => $order->public_reference,
            'note' => $note,
        ]);
    }
}

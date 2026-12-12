<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Gate;

/**
 * The most recent merchant orders (presentation orders never appear),
 * linking into the order screen. Visibility follows OrderPolicy.
 */
class LatestOrdersWidget extends TableWidget
{
    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && Gate::forUser($user)->allows('viewAny', Order::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('آخر الطلبات')
            ->description('أحدث طلبات المؤسسة فقط — طلبات العرض لا تظهر هنا.')
            ->query(fn () => Order::query()->merchant()->latest('created_at')->latest('id')->limit(8))
            ->columns([
                TextColumn::make('public_reference')->label('المرجع'),
                TextColumn::make('guest_name')->label('العميل'),
                TextColumn::make('total')->label('الإجمالي')->money('SAR'),
                TextColumn::make('status')->label('حالة الطلب')->badge()
                    ->formatStateUsing(fn (string $state): string => Order::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'confirmed' => 'info',
                        'completed' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('payment_status')->label('الدفع')->badge()
                    ->formatStateUsing(fn (string $state, Order $record): string => $record->paymentLabel()),
                TextColumn::make('fulfillment_status')->label('التنفيذ')->badge()
                    ->formatStateUsing(fn (string $state): string => Order::FULFILLMENT_LABELS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'delivery_failed', 'refused' => 'danger',
                        'delivered', 'picked_up' => 'success',
                        'shipped', 'preparing' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')->label('تاريخ الطلب')->dateTime('Y-m-d H:i'),
            ])
            ->recordUrl(fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record]))
            ->paginated(false)
            ->emptyStateHeading('لا طلبات مؤسسة بعد')
            ->emptyStateDescription('عند وصول أول طلب مؤسسة سيظهر هنا مباشرة.')
            ->emptyStateIcon('heroicon-o-shopping-bag');
    }
}

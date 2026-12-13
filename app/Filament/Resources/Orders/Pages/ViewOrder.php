<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\OrderPaymentRecord;
use App\Services\AuditLogger;
use App\Services\GuestOrderAccess;
use App\Services\OrderService;
use App\Services\Payments\PaymentLedgerService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Order detail with only the allowed transitions exposed. Sensitive
 * actions require owner/admin (OrderPolicy::manage) and are audited in
 * OrderService; staff may only mark preparation.
 */
class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        $manage = fn (Order $record): bool => auth()->user()?->can('manage', $record) ?? false;
        $prepare = fn (Order $record): bool => auth()->user()?->can('prepare', $record) ?? false;

        $actions = [
            Action::make('confirm')->label('تأكيد الطلب')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (Order $record) => $record->status === 'pending')
                ->authorize($manage)->requiresConfirmation()
                ->action(fn (Order $record) => $this->run(fn () => app(OrderService::class)->confirm($record, auth()->user()))),

            Action::make('cancel')->label('إلغاء وتحرير الحجز')->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn (Order $record) => in_array($record->status, ['pending', 'confirmed'], true)
                    && in_array($record->fulfillment_status, ['unfulfilled', 'preparing'], true))
                ->authorize($manage)
                ->schema([Textarea::make('reason')->label('سبب الإلغاء')->maxLength(190)])
                ->action(fn (Order $record, array $data) => $this->run(
                    fn () => app(OrderService::class)->cancel($record, auth()->user(), $data['reason'] ?? null)
                )),

            Action::make('prepare')->label('بدء التجهيز')->icon('heroicon-o-clipboard-document-check')
                ->visible(fn (Order $record) => $record->fulfillment_status === 'unfulfilled'
                    && in_array($record->status, ['pending', 'confirmed'], true))
                ->authorize($prepare)->requiresConfirmation()
                ->action(fn (Order $record) => $this->run(fn () => app(OrderService::class)->prepare($record, auth()->user()))),

            Action::make('dispatch')->label('خروج البضاعة (صرف المخزون)')->icon('heroicon-o-truck')->color('warning')
                ->visible(fn (Order $record) => $record->fulfillment_status === 'preparing')
                ->authorize($manage)->requiresConfirmation()
                ->modalDescription('سيُصرف المخزون المحجوز نهائيًا عند خروج البضاعة. لا يمكن تكرار الصرف.')
                ->action(fn (Order $record) => $this->run(fn () => app(OrderService::class)->dispatch($record, auth()->user()))),

            Action::make('deliver')->label('تأكيد التوصيل')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn (Order $record) => $record->fulfillment_status === 'shipped')
                ->authorize($manage)->requiresConfirmation()
                ->action(fn (Order $record) => $this->run(fn () => app(OrderService::class)->deliver($record, auth()->user()))),

            Action::make('deliveryFailed')->label('تسجيل فشل التوصيل')->icon('heroicon-o-exclamation-triangle')->color('warning')
                ->visible(fn (Order $record) => $record->fulfillment_status === 'shipped')
                ->authorize($manage)
                ->schema([Textarea::make('reason')->label('سبب فشل التوصيل')->maxLength(190)])
                ->action(fn (Order $record, array $data) => $this->run(
                    fn () => app(OrderService::class)->markDeliveryFailed($record, auth()->user(), $data['reason'] ?? null)
                )),

            Action::make('refused')->label('تسجيل رفض الاستلام')->icon('heroicon-o-hand-raised')->color('danger')
                ->visible(fn (Order $record) => $record->fulfillment_status === 'shipped')
                ->authorize($manage)
                ->schema([Textarea::make('reason')->label('سبب الرفض')->maxLength(190)])
                ->action(fn (Order $record, array $data) => $this->run(
                    fn () => app(OrderService::class)->markRefused($record, auth()->user(), $data['reason'] ?? null)
                )),

            Action::make('retryDelivery')->label('إعادة محاولة التوصيل')->icon('heroicon-o-arrow-path')
                ->visible(fn (Order $record) => $record->fulfillment_status === 'delivery_failed')
                ->authorize($manage)->requiresConfirmation()
                ->modalDescription('تخرج البضاعة مجددًا دون صرف مخزون جديد (صُرفت مرة واحدة عند الخروج الأول).')
                ->action(fn (Order $record) => $this->run(fn () => app(OrderService::class)->retryDelivery($record, auth()->user()))),

            Action::make('receiveBack')->label('استلام العودة للمستودع')->icon('heroicon-o-arrow-uturn-left')->color('success')
                ->visible(fn (Order $record) => in_array($record->fulfillment_status, ['delivery_failed', 'refused'], true))
                ->authorize($manage)
                ->modalDescription('السليم فقط يعود للمخزون القابل للبيع مرة واحدة؛ التالف يُوثَّق ولا يعود تلقائيًا. أي مبلغ محصّل ينتقل لانتظار الاسترداد.')
                // Damaged counts are BASE units, aggregated per product
                // across sale-unit lines (ADR-020).
                ->schema(fn (Order $record): array => $record->items
                    ->groupBy('product_id')
                    ->map(function ($items, $productId) {
                        $base = $items->sum(fn ($item) => $item->baseQuantity());

                        return TextInput::make('damaged_'.$productId)
                            ->label('تالف بالوحدات الأساسية: '.$items->first()->name.' (من '.$base.')')
                            ->numeric()->integer()->minValue(0)->maxValue((int) $base)->default(0);
                    })->values()->all())
                ->action(fn (Order $record, array $data) => $this->run(fn () => app(OrderService::class)->receiveBackToWarehouse(
                    $record,
                    auth()->user(),
                    collect($data)
                        ->filter(fn ($value, $key) => str_starts_with((string) $key, 'damaged_'))
                        ->mapWithKeys(fn ($value, $key) => [(int) str_replace('damaged_', '', (string) $key) => (int) $value])
                        ->filter(fn (int $value) => $value > 0)
                        ->all(),
                ))),

            Action::make('completePickup')->label('إكمال الاستلام')->icon('heroicon-o-shopping-bag')->color('success')
                ->visible(fn (Order $record) => $record->fulfillment_status === 'picked_up' && $record->status === 'confirmed')
                ->authorize($manage)->requiresConfirmation()
                ->action(fn (Order $record) => $this->run(fn () => app(OrderService::class)->completePickup($record, auth()->user()))),

            Action::make('recordCollection')->label('تسجيل تحصيل')->icon('heroicon-o-banknotes')->color('success')
                ->visible(fn (Order $record) => $record->remainingMinor() > 0
                    && ! in_array($record->status, ['cancelled', 'expired'], true))
                ->authorize($manage)
                ->modalDescription(fn (Order $record) => 'الرصيد المتبقي: '.Money::toDecimal($record->remainingMinor()).' ر.س. سجّل فقط مبلغًا استلمته فعليًا (نقد الاستلام أو تحويل مؤكد).')
                ->schema([
                    TextInput::make('amount')->label('المبلغ المحصّل (ر.س)')->numeric()->minValue(0.01)->required(),
                    Select::make('method')->label('طريقة التحصيل')->required()
                        ->options(array_intersect_key(OrderPaymentRecord::METHOD_LABELS, array_flip(PaymentLedgerService::MANUAL_METHODS)))
                        ->default('cash_on_delivery'),
                    TextInput::make('reference')->label('المرجع (رقم إشعار التحويل مثلًا)')->maxLength(120)
                        ->helperText('مرجع مكرر لنفس الطلب يُرفض حتى لا يُسجَّل المبلغ مرتين.'),
                    TextInput::make('note')->label('ملاحظة')->maxLength(190),
                ])
                ->action(fn (Order $record, array $data) => $this->run(fn () => app(PaymentLedgerService::class)->recordCollection(
                    $record, (string) $data['amount'], $data['method'],
                    $data['reference'] ?? null, auth()->user(), $data['note'] ?? null,
                ))),

            Action::make('markPaid')->label('تأكيد دفع يدوي')->icon('heroicon-o-credit-card')
                ->visible(fn (Order $record) => in_array($record->payment_status, ['unpaid', 'pending', 'failed', 'partially_paid'], true)
                    && ! in_array($record->status, ['cancelled', 'expired'], true))
                ->authorize($manage)->requiresConfirmation()
                ->modalDescription('للدفع عند الاستلام أو التحويل البنكي بعد التحقق الفعلي من الاستلام.')
                ->action(fn (Order $record) => $this->run(fn () => app(OrderService::class)->markPaidManually($record, auth()->user()))),

            Action::make('acceptLatePayment')->label('قبول دفع متأخر وإعادة حجز')->icon('heroicon-o-clock')->color('warning')
                ->visible(fn (Order $record) => $record->payment_status === 'paid_late_review')
                ->authorize($manage)->requiresConfirmation()
                ->modalDescription('يُعاد حجز المخزون ذريًا إن توفر؛ وإلا يبقى الطلب للمراجعة والاسترداد.')
                ->action(fn (Order $record) => $this->run(fn () => app(OrderService::class)->acceptLatePayment($record, auth()->user()))),

            Action::make('markRefunded')->label('تسجيل استرداد')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                ->visible(fn (Order $record) => $record->netCollectedMinor() > 0)
                ->authorize($manage)
                ->modalDescription(fn (Order $record) => 'صافي المحصّل القابل للاسترداد: '.Money::toDecimal($record->netCollectedMinor()).' ر.س. سجّل فقط بعد تنفيذ الاسترداد فعليًا للعميل؛ اترك المبلغ فارغًا لاسترداد الصافي كاملًا.')
                ->schema([
                    TextInput::make('amount')->label('مبلغ الاسترداد (ر.س) — فارغ = الكل')->numeric()->minValue(0.01),
                    TextInput::make('reference')->label('مرجع الاسترداد')->maxLength(120),
                ])
                ->action(fn (Order $record, array $data) => $this->run(fn () => app(OrderService::class)->markRefunded(
                    $record, auth()->user(),
                    partial: ! empty($data['amount']),
                    amount: ! empty($data['amount']) ? (string) $data['amount'] : null,
                    reference: $data['reference'] ?? null,
                ))),

            Action::make('approveReturn')->label('اعتماد الاسترجاع')->icon('heroicon-o-check-circle')
                ->visible(fn (Order $record) => $record->return_status === 'requested')
                ->authorize($manage)->requiresConfirmation()
                ->action(fn (Order $record) => $this->run(fn () => app(OrderService::class)->decideReturn($record, true, auth()->user()))),

            Action::make('rejectReturn')->label('رفض الاسترجاع')->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn (Order $record) => in_array($record->return_status, ['requested', 'approved'], true))
                ->authorize($manage)
                ->schema([Textarea::make('reason')->label('سبب الرفض (يُوثق ولا يلغي حقوق المستهلك النظامية)')->required()->maxLength(190)])
                ->action(fn (Order $record, array $data) => $this->run(
                    fn () => app(OrderService::class)->decideReturn($record, false, auth()->user(), $data['reason'])
                )),

            Action::make('receiveReturn')->label('استلام مرتجع (كلي/جزئي)')->icon('heroicon-o-inbox-arrow-down')->color('success')
                ->visible(fn (Order $record) => in_array($record->return_status, ['approved', 'partially_received'], true))
                ->authorize($manage)
                ->modalDescription('حدّد لكل بند الكمية السليمة والتالفة المستلمة الآن. السليم فقط يعود للمخزون القابل للبيع؛ التالف يُوثَّق ولا يعود. لا يمكن تجاوز المباع مطروحًا منه المسترجع سابقًا، ويمكن الاستلام على دفعات. مبلغ الاسترداد اختياري ويُسجَّل في سجل التحصيل مرتبطًا بهذا الاستلام ولا يتجاوز صافي المحصّل.')
                ->schema(function (Order $record): array {
                    $fields = [];
                    foreach ($record->items as $item) {
                        $returnable = $item->returnableQuantity();
                        $fields[] = TextInput::make('sound_'.$item->id)
                            ->label('سليم: '.$item->name.' (المتبقي القابل للاسترجاع '.$returnable.' من '.$item->quantity.')')
                            ->numeric()->integer()->minValue(0)->maxValue($returnable)->default($returnable);
                        $fields[] = TextInput::make('damaged_'.$item->id)
                            ->label('تالف: '.$item->name)
                            ->numeric()->integer()->minValue(0)->maxValue($returnable)->default(0);
                    }
                    $fields[] = TextInput::make('refund_amount')
                        ->label('مبلغ الاسترداد مع هذا الاستلام (ر.س) — اختياري')
                        ->numeric()->minValue(0.01)
                        ->helperText('صافي المحصّل الحالي: '.Money::toDecimal($record->netCollectedMinor()).' ر.س. اتركه فارغًا إن لم يُنفَّذ الاسترداد بعد.');
                    $fields[] = TextInput::make('refund_reference')->label('مرجع الاسترداد')->maxLength(120);
                    $fields[] = Hidden::make('idempotency_key')
                        ->default(fn (): string => (string) Str::uuid());

                    return $fields;
                })
                ->action(function (Order $record, array $data): void {
                    $lines = [];
                    foreach ($record->items as $item) {
                        $lines[$item->id] = [
                            'sound' => (int) ($data['sound_'.$item->id] ?? 0),
                            'damaged' => (int) ($data['damaged_'.$item->id] ?? 0),
                        ];
                    }
                    $this->run(fn () => app(OrderService::class)->receivePartialReturn(
                        $record,
                        $lines,
                        (string) ($data['idempotency_key'] ?? Str::uuid()),
                        auth()->user(),
                        refundAmount: ! empty($data['refund_amount']) ? (string) $data['refund_amount'] : null,
                        refundReference: $data['refund_reference'] ?? null,
                    ));
                }),

            Action::make('closeReturn')->label('إغلاق الاسترجاع')->icon('heroicon-o-lock-closed')
                ->visible(fn (Order $record) => $record->return_status === 'received' && $record->netCollectedMinor() <= 0)
                ->authorize($manage)->requiresConfirmation()
                ->action(fn (Order $record) => $this->run(fn () => app(OrderService::class)->closeReturn($record, auth()->user()))),

            Action::make('reissueGuestToken')->label('إعادة إصدار رمز تتبع الضيف')->icon('heroicon-o-key')
                ->authorize($manage)->requiresConfirmation()
                ->modalDescription('سيُلغى الرمز السابق فورًا. الرمز الجديد يُعرض مرة واحدة فقط ولا يُحفظ ولا يُسجل.')
                ->action(function (Order $record): void {
                    $raw = app(GuestOrderAccess::class)->issue($record);
                    app(AuditLogger::class)->log('order.guest_token_reissued', $record, null, ['reissued' => true], auth()->user());
                    Notification::make()->success()
                        ->title('رمز التتبع الجديد (يُعرض مرة واحدة)')
                        ->body($raw)
                        ->persistent()
                        ->send();
                    $this->record = $record->fresh();
                }),

            Action::make('revokeGuestToken')->label('إلغاء رمز تتبع الضيف')->icon('heroicon-o-no-symbol')->color('danger')
                ->visible(fn (Order $record) => $record->guest_token_hash !== null)
                ->authorize($manage)->requiresConfirmation()
                ->action(function (Order $record): void {
                    app(GuestOrderAccess::class)->revoke($record);
                    app(AuditLogger::class)->log('order.guest_token_revoked', $record, null, ['revoked' => true], auth()->user());
                    Notification::make()->success()->title('أُلغي رمز التتبع')->send();
                    $this->record = $record->fresh();
                }),
        ];

        return self::groupActions($actions);
    }

    /**
     * Presentation grouping only: every action keeps its own visible()
     * state rule and authorize() permission check, so an action that
     * does not apply to the current order state — or to the current
     * user's role — never appears, exactly as before. The single most
     * likely next step stays as a standalone button; the rest sit in
     * labelled dropdowns instead of one long row of buttons.
     *
     * @param  array<int, Action>  $actions
     * @return array<int, Action|ActionGroup>
     */
    private static function groupActions(array $actions): array
    {
        $byName = [];
        foreach ($actions as $action) {
            $byName[$action->getName()] = $action;
        }
        $pick = fn (array $names): array => array_values(array_filter(
            array_map(fn (string $name) => $byName[$name] ?? null, $names),
        ));

        return [
            ...$pick(['confirm', 'prepare', 'dispatch', 'deliver', 'completePickup', 'retryDelivery']),
            ActionGroup::make($pick([
                'deliveryFailed', 'refused', 'receiveBack', 'cancel',
            ]))->label('التنفيذ والتوصيل')->icon('heroicon-o-truck')->button()->color('gray'),
            ActionGroup::make($pick([
                'recordCollection', 'markPaid', 'acceptLatePayment', 'markRefunded',
            ]))->label('الدفع والتحصيل')->icon('heroicon-o-banknotes')->button()->color('gray'),
            ActionGroup::make($pick([
                'approveReturn', 'receiveReturn', 'rejectReturn', 'closeReturn',
            ]))->label('الاسترجاع')->icon('heroicon-o-arrow-uturn-left')->button()->color('gray'),
            ActionGroup::make($pick([
                'reissueGuestToken', 'revokeGuestToken',
            ]))->label('رمز تتبع العميل')->icon('heroicon-o-key')->button()->color('gray'),
        ];
    }

    private function run(callable $operation): void
    {
        try {
            $operation();
            Notification::make()->success()->title('تم تنفيذ العملية')->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('تعذر التنفيذ')
                ->body(collect($e->errors())->flatten()->first())->send();
        }
        $this->record = $this->record->fresh();
    }
}

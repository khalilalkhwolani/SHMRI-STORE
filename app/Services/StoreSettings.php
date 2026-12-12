<?php

namespace App\Services;

use App\Models\DeliveryZone;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Configurable store settings persisted in `store_settings`, falling back to
 * `config/store.php` (env) defaults. Commercial values are never invented:
 * empty merchant values stay empty, fees/tax/payment methods stay disabled
 * until the merchant configures and approves them, and production sales
 * activation stays blocked server-side until the compliance gate.
 */
class StoreSettings
{
    public const MODES = ['catalog', 'inquiry', 'sales'];

    /**
     * Selectable storefront fonts (owner decision 2026-12-13): one admin
     * setting switches the whole store. Open-licensed Arabic families
     * served by Google Fonts; only the selected family is loaded on the
     * storefront. `google` is the css2 family parameter (needed weights).
     *
     * @var array<string, array{label: string, family: string, google: string}>
     */
    public const FONTS = [
        'tajawal' => ['label' => 'تجوّل', 'family' => 'Tajawal', 'google' => 'Tajawal:wght@400;500;700;800'],
        'almarai' => ['label' => 'المراعي', 'family' => 'Almarai', 'google' => 'Almarai:wght@400;700;800'],
        'cairo' => ['label' => 'القاهرة', 'family' => 'Cairo', 'google' => 'Cairo:wght@400;500;600;700;800'],
        'alexandria' => ['label' => 'الإسكندرية', 'family' => 'Alexandria', 'google' => 'Alexandria:wght@400;500;600;700;800'],
        'ibm-plex' => ['label' => 'IBM Plex Sans Arabic', 'family' => 'IBM Plex Sans Arabic', 'google' => 'IBM+Plex+Sans+Arabic:wght@400;500;600;700'],
    ];

    public const DEFAULT_FONT = 'tajawal';

    private const CACHE_KEY = 'store-settings.values';

    /** @var list<string> */
    private const BOOLEAN_KEYS = [
        'sales_enabled', 'pickup_enabled', 'delivery_enabled', 'tax_enabled',
        'prices_include_tax', 'fake_payment_enabled', 'cod_enabled',
        'bank_transfer_enabled', 'demo_commerce_enabled', 'free_delivery_enabled',
    ];

    /** @var list<string> */
    private const INTEGER_KEYS = ['reservation_expiry_minutes', 'guest_token_expiry_days', 'cart_max_quantity'];

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'store_name' => config('store.name'),
            'english_name' => config('store.english_name'),
            'legal_name' => config('store.legal_name'),
            'currency' => config('store.currency', 'SAR'),
            'timezone' => config('store.timezone', 'Asia/Riyadh'),
            'store_font' => self::DEFAULT_FONT,
            'mode' => config('store.mode', 'inquiry'),
            'sales_enabled' => (bool) config('store.sales_enabled', false),
            'contact_phone' => config('store.contact.phone'),
            'contact_email' => config('store.contact.email'),
            'contact_address' => config('store.contact.address'),
            // Commerce structure: safe, inactive defaults. No commercial
            // value below is assumed; the merchant configures real values.
            'pickup_enabled' => false,
            'delivery_enabled' => false,
            // Flat approved fee, used only when no delivery zones exist.
            // Zones/fees/durations live in `delivery_zones` (Filament),
            // not in a JSON setting. Null = no approved fee (never free).
            'delivery_fee' => null,
            'delivery_time_text' => null, // disclosed before checkout when set
            // Free delivery (owner directive): orders whose products
            // subtotal is strictly above the threshold, in zones the
            // merchant marks as included. Basis documented in
            // docs/BUSINESS-RULES.md. Configurable; on by default per
            // directive, threshold 500.00 SAR.
            'free_delivery_enabled' => true,
            'free_delivery_threshold' => '500.00',
            'tax_enabled' => false,
            'tax_rate_percent' => null,
            'prices_include_tax' => false,
            'minimum_order_amount' => null,
            'reservation_expiry_minutes' => 60,
            'guest_token_expiry_days' => 30,
            'cart_max_quantity' => 999,
            'fake_payment_enabled' => false, // development/testing only
            'demo_commerce_enabled' => false, // local owner presentation only, never production
            'presentation_snapshot' => null, // JSON of merchant settings restored when presentation stops
            'cod_enabled' => false,
            'bank_transfer_enabled' => false,
            'bank_transfer_instructions' => null,
            'checkout_policy_text' => 'أوافق على سياسات المتجر المنشورة (الطلب والإلغاء والاستبدال والاسترجاع والخصوصية) كما هي معروضة قبل تأكيد الطلب.',
            'admin_notification_email' => null,
            // Pending merchant/invoice data (empty until provided+approved).
            'commercial_registration' => null,
            'tax_number' => null,
            'invoice_address' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, function (): array {
            try {
                return StoreSetting::query()->pluck('value', 'key')->all();
            } catch (QueryException) {
                // Table not migrated yet (fresh install): use config defaults.
                return [];
            }
        });

        $values = $this->defaults();
        foreach ($stored as $key => $value) {
            if (! array_key_exists($key, $values)) {
                continue;
            }
            if (in_array($key, self::BOOLEAN_KEYS, true)) {
                $values[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            } elseif (in_array($key, self::INTEGER_KEYS, true)) {
                $values[$key] = $value === null || $value === '' ? $values[$key] : (int) $value;
            } else {
                $values[$key] = $value;
            }
        }

        foreach ($values as $key => $value) {
            if ($value === '') {
                $values[$key] = null;
            }
        }

        if (! in_array($values['mode'], self::MODES, true)) {
            $values['mode'] = 'inquiry';
        }

        if (! isset(self::FONTS[$values['store_font'] ?? ''])) {
            $values['store_font'] = self::DEFAULT_FONT;
        }

        return $values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /**
     * The selected storefront font definition.
     *
     * @return array{key: string, label: string, family: string, google: string}
     */
    public function font(): array
    {
        $key = (string) $this->get('store_font', self::DEFAULT_FONT);
        if (! isset(self::FONTS[$key])) {
            $key = self::DEFAULT_FONT;
        }

        return ['key' => $key, ...self::FONTS[$key]];
    }

    /** CSS font-family stack for the selected font (single --font-ar token). */
    public function fontCssFamily(): string
    {
        return "'".$this->font()['family']."', 'Noto Sans Arabic', Tahoma, Arial, sans-serif";
    }

    public function mode(): string
    {
        return (string) $this->get('mode', 'inquiry');
    }

    public function inquiryEnabled(): bool
    {
        return $this->mode() !== 'catalog';
    }

    /**
     * Direct sales are effective only in sales mode with the flag on, and
     * never in production until the compliance gate is met — even if a
     * stale setting says otherwise (defence in depth).
     */
    public function salesEnabled(): bool
    {
        if (app()->environment('production')) {
            return false;
        }

        return $this->mode() === 'sales' && (bool) $this->get('sales_enabled', false);
    }

    /** Owner demo-commerce preview: local/testing only, hard-blocked in production. */
    public function demoCommerceEnabled(): bool
    {
        return ! app()->environment('production') && (bool) $this->get('demo_commerce_enabled', false);
    }

    /** Fake payment provider: development/testing only, hard-blocked in production. */
    public function fakePaymentEnabled(): bool
    {
        return ! app()->environment('production') && (bool) $this->get('fake_payment_enabled', false);
    }

    /**
     * Selectable delivery zones from `delivery_zones`: active zones with
     * a merchant-approved fee only. A zone without an approved fee is
     * never offered (missing fee is not free delivery).
     *
     * @return list<array{id: int, name: string, fee: string, delivery_time_text: ?string, free_delivery_included: bool}>
     */
    public function shippingZones(): array
    {
        try {
            return DeliveryZone::query()->selectable()->get()
                ->map(fn (DeliveryZone $zone): array => [
                    'id' => $zone->id,
                    'name' => $zone->name,
                    'fee' => (string) $zone->fee,
                    'delivery_time_text' => $zone->delivery_time_text,
                    'free_delivery_included' => (bool) $zone->free_delivery_included,
                ])->all();
        } catch (QueryException) {
            return []; // table not migrated yet (fresh install)
        }
    }

    /**
     * Announced delivery zones from `delivery_zones`: every active zone,
     * including ones whose fee is not approved yet (`fee = null`,
     * `checkout_available = false`). These are what checkout and the
     * delivery-areas page list (ADR-018); completing a delivery order
     * still requires an approved fee, enforced in CheckoutService.
     *
     * @return list<array{id: int, name: string, fee: ?string, delivery_time_text: ?string, free_delivery_included: bool, checkout_available: bool}>
     */
    public function announcedDeliveryZones(): array
    {
        try {
            return DeliveryZone::query()->announced()->get()
                ->map(fn (DeliveryZone $zone): array => [
                    'id' => $zone->id,
                    'name' => $zone->name,
                    'fee' => $zone->fee === null ? null : (string) $zone->fee,
                    'delivery_time_text' => $zone->delivery_time_text,
                    'free_delivery_included' => (bool) $zone->free_delivery_included,
                    'checkout_available' => $zone->isCheckoutable(),
                ])->all();
        } catch (QueryException) {
            return []; // table not migrated yet (fresh install)
        }
    }

    /** Whether any active zone exists at all (even without a fee). */
    public function hasActiveDeliveryZones(): bool
    {
        try {
            return DeliveryZone::query()->where('is_active', true)->exists();
        } catch (QueryException) {
            return false;
        }
    }

    /**
     * Payment methods currently offered at checkout. No production method
     * is active by default; each needs merchant configuration/approval.
     *
     * @return list<array{key: string, label: string, instructions: ?string}>
     */
    public function paymentMethods(): array
    {
        // No payment method is production-active without merchant
        // approval + compliance gate; sales themselves are blocked in
        // production, and no method is even offered there.
        if (app()->environment('production')) {
            return [];
        }
        // The fake provider is an internal test double only: it is never
        // offered to customers as electronic payment. An electronic method
        // appears here only when a real, merchant-approved provider is
        // configured (none is yet) — until then checkout offers cash on
        // delivery and bank transfer only.
        $methods = [];
        if ((bool) $this->get('cod_enabled', false)) {
            $methods[] = ['key' => 'cash_on_delivery', 'label' => 'الدفع عند الاستلام', 'instructions' => 'ادفع نقدًا أو بالبطاقة عند استلام طلبك.'];
        }
        if ((bool) $this->get('bank_transfer_enabled', false)) {
            $methods[] = [
                'key' => 'bank_transfer',
                'label' => 'تحويل بنكي',
                'instructions' => $this->get('bank_transfer_instructions'),
            ];
        }

        return $methods;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values, ?User $actor = null): void
    {
        $allowed = array_keys($this->defaults());
        $values = array_intersect_key($values, array_flip($allowed));

        if (isset($values['mode']) && ! in_array($values['mode'], self::MODES, true)) {
            throw ValidationException::withMessages(['mode' => 'وضع تشغيل غير صالح.']);
        }

        if (isset($values['store_font']) && ! isset(self::FONTS[$values['store_font']])) {
            throw ValidationException::withMessages(['store_font' => 'خط غير صالح. اختر خطًا من القائمة.']);
        }

        $bool = fn (string $key): bool => array_key_exists($key, $values)
            ? filter_var($values[$key], FILTER_VALIDATE_BOOLEAN)
            : (bool) $this->get($key, false);

        if (app()->environment('production') && $bool('sales_enabled')) {
            throw ValidationException::withMessages([
                'sales_enabled' => 'تفعيل البيع المباشر في الإنتاج محجوب حتى اكتمال بوابة الامتثال واعتماد بيانات المؤسسة.',
            ]);
        }

        if (app()->environment('production') && $bool('demo_commerce_enabled')) {
            throw ValidationException::withMessages([
                'demo_commerce_enabled' => 'وضع العرض محجوب في الإنتاج.',
            ]);
        }

        if (app()->environment('production') && $bool('fake_payment_enabled')) {
            throw ValidationException::withMessages([
                'fake_payment_enabled' => 'الدفع الإلكتروني محجوب في الإنتاج حتى اعتماد مزود دفع.',
            ]);
        }

        if (app()->environment('production') && ($bool('cod_enabled') || $bool('bank_transfer_enabled'))) {
            throw ValidationException::withMessages([
                'cod_enabled' => 'الدفع عند الاستلام والتحويل البنكي غير مفعّلين إنتاجيًا دون اعتماد المؤسسة وبوابة الامتثال.',
            ]);
        }

        foreach (['delivery_fee', 'minimum_order_amount', 'free_delivery_threshold'] as $key) {
            if (isset($values[$key]) && $values[$key] !== '' && $values[$key] !== null && (! is_numeric($values[$key]) || (float) $values[$key] < 0)) {
                throw ValidationException::withMessages([$key => 'قيمة مالية غير صالحة.']);
            }
        }

        if (isset($values['tax_rate_percent']) && $values['tax_rate_percent'] !== ''
            && (! is_numeric($values['tax_rate_percent']) || (float) $values['tax_rate_percent'] < 0 || (float) $values['tax_rate_percent'] > 100)) {
            throw ValidationException::withMessages(['tax_rate_percent' => 'نسبة ضريبة غير صالحة.']);
        }

        if ($bool('tax_enabled')) {
            $rate = $values['tax_rate_percent'] ?? $this->get('tax_rate_percent');
            if ($rate === null || $rate === '' || ! is_numeric($rate)) {
                throw ValidationException::withMessages([
                    'tax_rate_percent' => 'لا يمكن تفعيل الضريبة دون نسبة معتمدة من المؤسسة.',
                ]);
            }
        }

        if ($bool('free_delivery_enabled')) {
            $threshold = array_key_exists('free_delivery_threshold', $values)
                ? $values['free_delivery_threshold'] : $this->get('free_delivery_threshold');
            if ($threshold === null || $threshold === '' || ! is_numeric($threshold) || (float) $threshold < 0) {
                throw ValidationException::withMessages([
                    'free_delivery_threshold' => 'لا يمكن تفعيل التوصيل المجاني دون حد صالح.',
                ]);
            }
        }

        foreach (self::INTEGER_KEYS as $key) {
            if (isset($values[$key]) && (! is_numeric($values[$key]) || (int) $values[$key] < 1)) {
                throw ValidationException::withMessages([$key => 'قيمة عددية غير صالحة.']);
            }
        }

        $old = $this->all();

        DB::transaction(function () use ($values): void {
            foreach ($values as $key => $value) {
                StoreSetting::query()->updateOrCreate(
                    ['key' => $key],
                    ['value' => is_bool($value) ? ($value ? '1' : '0') : ($value === null ? null : (string) $value)],
                );
            }
        });

        Cache::forget(self::CACHE_KEY);

        $new = $this->all();
        $changedOld = [];
        $changedNew = [];
        foreach ($values as $key => $value) {
            if (($old[$key] ?? null) !== ($new[$key] ?? null)) {
                $changedOld[$key] = $old[$key] ?? null;
                $changedNew[$key] = $new[$key] ?? null;
            }
        }

        if ($changedNew !== []) {
            app(AuditLogger::class)->log('store_settings.updated', null, $changedOld, $changedNew, $actor);
        }
    }
}

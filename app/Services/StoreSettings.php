<?php

namespace App\Services;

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

    private const CACHE_KEY = 'store-settings.values';

    /** @var list<string> */
    private const BOOLEAN_KEYS = [
        'sales_enabled', 'pickup_enabled', 'delivery_enabled', 'tax_enabled',
        'prices_include_tax', 'fake_payment_enabled', 'cod_enabled',
        'bank_transfer_enabled', 'demo_commerce_enabled',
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
            'mode' => config('store.mode', 'inquiry'),
            'sales_enabled' => (bool) config('store.sales_enabled', false),
            'contact_phone' => config('store.contact.phone'),
            'contact_email' => config('store.contact.email'),
            'contact_address' => config('store.contact.address'),
            // Commerce structure: safe, inactive defaults. No commercial
            // value below is assumed; the merchant configures real values.
            'pickup_enabled' => false,
            'delivery_enabled' => false,
            'delivery_fee' => null, // decimal string when configured
            'shipping_zones' => null, // JSON: [{"name":"...","fee":"0.00"}]
            'delivery_time_text' => null, // disclosed before checkout when set
            'tax_enabled' => false,
            'tax_rate_percent' => null,
            'prices_include_tax' => false,
            'minimum_order_amount' => null,
            'reservation_expiry_minutes' => 60,
            'guest_token_expiry_days' => 30,
            'cart_max_quantity' => 999,
            'fake_payment_enabled' => false, // development/testing only
            'demo_commerce_enabled' => false, // local owner demo only, never production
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

        return $values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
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
     * Configured shipping zones (name + fee). Empty until the merchant
     * defines real zones/fees; nothing is assumed.
     *
     * @return list<array{name: string, fee: string}>
     */
    public function shippingZones(): array
    {
        $raw = $this->get('shipping_zones');
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }
        $zones = [];
        foreach ($decoded as $zone) {
            if (is_array($zone) && isset($zone['name'], $zone['fee']) && is_numeric($zone['fee']) && (float) $zone['fee'] >= 0) {
                $zones[] = ['name' => (string) $zone['name'], 'fee' => number_format((float) $zone['fee'], 2, '.', '')];
            }
        }

        return $zones;
    }

    /**
     * Payment methods currently offered at checkout. No production method
     * is active by default; each needs merchant configuration/approval.
     *
     * @return list<array{key: string, label: string, instructions: ?string}>
     */
    public function paymentMethods(): array
    {
        $methods = [];
        if ($this->fakePaymentEnabled()) {
            $methods[] = ['key' => 'fake', 'label' => $this->demoCommerceEnabled() ? 'دفع تجريبي (معاينة)' : 'دفع تجريبي (بيئة تطوير فقط)', 'instructions' => $this->demoCommerceEnabled() ? 'وضع تجربة للمالك: لا يُحصَّل أي مبلغ حقيقي.' : null];
        }
        if ((bool) $this->get('cod_enabled', false)) {
            $methods[] = ['key' => 'cash_on_delivery', 'label' => 'الدفع عند الاستلام', 'instructions' => null];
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
                'demo_commerce_enabled' => 'وضع تجربة الشراء محجوب في الإنتاج دائمًا؛ هو لمعاينة المالك محليًا فقط.',
            ]);
        }

        if (app()->environment('production') && $bool('fake_payment_enabled')) {
            throw ValidationException::withMessages([
                'fake_payment_enabled' => 'الدفع التجريبي محجوب في الإنتاج دائمًا؛ هو للتطوير والاختبار فقط.',
            ]);
        }

        foreach (['delivery_fee', 'minimum_order_amount'] as $key) {
            if (isset($values[$key]) && $values[$key] !== '' && (! is_numeric($values[$key]) || (float) $values[$key] < 0)) {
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

        foreach (self::INTEGER_KEYS as $key) {
            if (isset($values[$key]) && (! is_numeric($values[$key]) || (int) $values[$key] < 1)) {
                throw ValidationException::withMessages([$key => 'قيمة عددية غير صالحة.']);
            }
        }

        if (isset($values['shipping_zones']) && is_string($values['shipping_zones']) && trim($values['shipping_zones']) !== '') {
            $decoded = json_decode($values['shipping_zones'], true);
            if (! is_array($decoded)) {
                throw ValidationException::withMessages(['shipping_zones' => 'مناطق الشحن يجب أن تكون JSON صالحًا.']);
            }
            foreach ($decoded as $zone) {
                if (! is_array($zone) || ! isset($zone['name'], $zone['fee']) || ! is_numeric($zone['fee']) || (float) $zone['fee'] < 0) {
                    throw ValidationException::withMessages(['shipping_zones' => 'كل منطقة شحن تحتاج اسمًا ورسمًا غير سالب.']);
                }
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

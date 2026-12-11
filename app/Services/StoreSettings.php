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
 * empty contact values stay empty until the merchant provides them.
 */
class StoreSettings
{
    public const MODES = ['catalog', 'inquiry', 'sales'];

    private const CACHE_KEY = 'store-settings.values';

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
            if (array_key_exists($key, $values)) {
                $values[$key] = $key === 'sales_enabled'
                    ? filter_var($value, FILTER_VALIDATE_BOOLEAN)
                    : $value;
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
     * Direct sales are effective only in sales mode with the flag on.
     * Production activation stays blocked until the compliance gate is met.
     */
    public function salesEnabled(): bool
    {
        return $this->mode() === 'sales' && (bool) $this->get('sales_enabled', false);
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

        $salesEnabled = array_key_exists('sales_enabled', $values)
            ? filter_var($values['sales_enabled'], FILTER_VALIDATE_BOOLEAN)
            : (bool) $this->get('sales_enabled', false);

        if ($salesEnabled && app()->environment('production')) {
            throw ValidationException::withMessages([
                'sales_enabled' => 'تفعيل البيع المباشر في الإنتاج محجوب حتى اكتمال بوابة الامتثال واعتماد بيانات المؤسسة.',
            ]);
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

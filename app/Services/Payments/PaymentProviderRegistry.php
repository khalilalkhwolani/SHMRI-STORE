<?php

namespace App\Services\Payments;

use Illuminate\Contracts\Container\Container;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Single registration point for payment providers.
 *
 * Providers are declared in config/store.php under `payment_providers`
 * (key => class-string, or key => ['class' => ..., 'production_allowed'
 * => bool]) or registered at runtime via register(). Payment logic asks
 * the registry for a provider by key; adding a real provider later is a
 * config entry plus a PaymentProvider implementation — no change to the
 * payment flow. No real provider is registered or active by default, and
 * providers flagged production_allowed=false (the fake) are hard-blocked
 * in production at selection time, before instantiation.
 */
class PaymentProviderRegistry
{
    /** @var array<string, array{class: class-string, production_allowed: bool}> */
    private array $providers = [];

    public function __construct(private readonly Container $container)
    {
        foreach ((array) config('store.payment_providers', []) as $key => $definition) {
            if (is_string($definition)) {
                $definition = ['class' => $definition, 'production_allowed' => true];
            }
            if (is_array($definition) && isset($definition['class']) && is_string($definition['class'])) {
                $this->providers[(string) $key] = [
                    'class' => $definition['class'],
                    'production_allowed' => (bool) ($definition['production_allowed'] ?? true),
                ];
            }
        }
    }

    /** @param class-string $providerClass */
    public function register(string $key, string $providerClass, bool $productionAllowed = true): void
    {
        $this->providers[$key] = ['class' => $providerClass, 'production_allowed' => $productionAllowed];
    }

    public function has(string $key): bool
    {
        return isset($this->providers[$key]);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->providers);
    }

    public function get(string $key): PaymentProvider
    {
        if (! isset($this->providers[$key])) {
            throw new InvalidArgumentException("مزود دفع غير مسجّل: {$key}");
        }

        $definition = $this->providers[$key];

        if (! $definition['production_allowed'] && app()->environment('production')) {
            throw ValidationException::withMessages([
                'payment' => "مزود الدفع {$key} محجوب في الإنتاج؛ هو للتطوير والاختبار فقط.",
            ]);
        }

        $provider = $this->container->make($definition['class']);

        if (! $provider instanceof PaymentProvider) {
            throw new RuntimeException("مزود الدفع {$key} لا ينفّذ عقد PaymentProvider.");
        }
        if ($provider->key() !== $key) {
            throw new RuntimeException("مفتاح مزود الدفع {$provider->key()} لا يطابق مفتاح تسجيله {$key}.");
        }

        return $provider;
    }
}

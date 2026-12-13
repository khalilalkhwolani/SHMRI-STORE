<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\Banner;
use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\Inquiry;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\StockMovement;
use App\Models\StorePage;
use App\Models\StoreSetting;
use App\Models\User;
use App\Policies\AuditLogPolicy;
use App\Policies\BannerPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\DeliveryZonePolicy;
use App\Policies\InquiryPolicy;
use App\Policies\OrderPolicy;
use App\Policies\ProductImagePolicy;
use App\Policies\ProductPolicy;
use App\Policies\StockMovementPolicy;
use App\Policies\StorePagePolicy;
use App\Policies\StoreSettingPolicy;
use App\Policies\UserPolicy;
use App\Services\AuditLogger;
use App\Services\Payments\PaymentProviderRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentProviderRegistry::class);
    }

    public function boot(): void
    {
        // Keep all generated asset and navigation URLs HTTPS behind the TLS proxy.
        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(ProductImage::class, ProductImagePolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Inquiry::class, InquiryPolicy::class);
        Gate::policy(StorePage::class, StorePagePolicy::class);
        Gate::policy(Banner::class, BannerPolicy::class);
        Gate::policy(StockMovement::class, StockMovementPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(StoreSetting::class, StoreSettingPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(DeliveryZone::class, DeliveryZonePolicy::class);

        $this->registerAuditHooks();
    }

    /**
     * Audit sensitive operations: staff account lifecycle and role changes,
     * and deletions of catalog/content/inquiry records. Stock adjustments
     * and settings changes are audited in their services.
     */
    private function registerAuditHooks(): void
    {
        User::created(function (User $user): void {
            app(AuditLogger::class)->log('user.created', $user, null, [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => $user->is_active,
            ]);
        });

        User::updated(function (User $user): void {
            $changes = array_intersect_key(
                $user->getChanges(),
                array_flip(['name', 'email', 'role', 'is_active', 'password']),
            );

            if ($changes === []) {
                return;
            }

            $old = [];
            $new = [];
            foreach (array_keys($changes) as $key) {
                if ($key === 'password') {
                    $old['password_changed'] = true;
                    $new['password_changed'] = true;

                    continue;
                }
                $old[$key] = $user->getOriginal($key);
                $new[$key] = $user->getAttribute($key);
            }

            app(AuditLogger::class)->log('user.updated', $user, $old, $new);
        });

        User::deleted(function (User $user): void {
            app(AuditLogger::class)->log('user.deleted', $user, [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ]);
        });

        foreach ([Product::class, Category::class, Banner::class, StorePage::class, Inquiry::class] as $modelClass) {
            $modelClass::deleted(function (Model $model) use ($modelClass): void {
                $label = $model->getAttribute('name') ?? $model->getAttribute('title') ?? (string) $model->getKey();

                app(AuditLogger::class)->log(
                    strtolower(class_basename($modelClass)).'.deleted',
                    $model,
                    ['label' => $label],
                );
            });
        }

        ProductImage::deleted(function (ProductImage $image): void {
            if ($image->image_path) {
                Storage::disk('public')->delete($image->image_path);
            }
        });
    }
}

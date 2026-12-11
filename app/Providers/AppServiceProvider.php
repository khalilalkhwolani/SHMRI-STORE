<?php

namespace App\Providers;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StorePage;
use App\Policies\BannerPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\InquiryPolicy;
use App\Policies\ProductPolicy;
use App\Policies\StockMovementPolicy;
use App\Policies\StorePagePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Register concrete services here when the application needs them.
    }

    public function boot(): void
    {
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Inquiry::class, InquiryPolicy::class);
        Gate::policy(StorePage::class, StorePagePolicy::class);
        Gate::policy(Banner::class, BannerPolicy::class);
        Gate::policy(StockMovement::class, StockMovementPolicy::class);
    }
}

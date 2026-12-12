<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\StoreSettingsPage;
use App\Filament\Resources\DeliveryZones\DeliveryZoneResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreSetting;
use Filament\Actions\Action;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Gate;

/**
 * Quick actions to the most used merchant screens. Each action is
 * shown only when the current user's policy allows the destination:
 * product creation and orders follow their policies (all panel
 * roles), delivery zones and store settings are owner/admin only.
 * The destination pages re-check authorization server-side as usual.
 */
class QuickActionsWidget extends Widget implements HasSchemas
{
    use InteractsWithSchemas;

    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.quick-actions-widget';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasAnyRole(['owner', 'admin', 'staff']);
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        $user = auth()->user();
        $gate = Gate::forUser($user);
        $actions = [];

        if ($gate->allows('create', Product::class)) {
            $actions[] = Action::make('newProduct')
                ->label('منتج جديد')
                ->icon('heroicon-o-plus-circle')
                ->url(ProductResource::getUrl('create'));
        }

        if ($gate->allows('viewAny', Order::class)) {
            $actions[] = Action::make('orders')
                ->label('الطلبات')
                ->icon('heroicon-o-shopping-bag')
                ->outlined()
                ->url(OrderResource::getUrl('index').'?tableFilters[is_presentation][value]=0');
        }

        if ($gate->allows('viewAny', DeliveryZone::class)) {
            $actions[] = Action::make('deliveryZones')
                ->label('مناطق التوصيل')
                ->icon('heroicon-o-truck')
                ->outlined()
                ->url(DeliveryZoneResource::getUrl('index'));
        }

        if ($gate->allows('viewAny', StoreSetting::class)) {
            $actions[] = Action::make('storeSettings')
                ->label('إعدادات المتجر')
                ->icon('heroicon-o-cog-6-tooth')
                ->outlined()
                ->url(StoreSettingsPage::getUrl());
        }

        return $schema->components([
            Section::make('إجراءات سريعة')
                ->description('اختصارات لأكثر الشاشات استخدامًا، وتظهر بحسب صلاحيات دورك.')
                ->schema([
                    Actions::make($actions)->fullWidth(),
                ]),
        ]);
    }
}

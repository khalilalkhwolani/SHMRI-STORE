<?php

namespace App\Filament\Resources\DeliveryZones;

use App\Filament\Resources\DeliveryZones\Pages\CreateDeliveryZone;
use App\Filament\Resources\DeliveryZones\Pages\EditDeliveryZone;
use App\Filament\Resources\DeliveryZones\Pages\ListDeliveryZones;
use App\Filament\Support\TableDefaults;
use App\Models\DeliveryZone;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Delivery zones/fees/durations as structured records (no JSON).
 * Active zones are announced to customers (checkout + delivery-areas
 * page, ADR-018); a zone without an approved fee is announced as
 * fee-pending and cannot complete a delivery order — missing fee is
 * never presented or charged as free delivery.
 */
class DeliveryZoneResource extends Resource
{
    protected static ?string $model = DeliveryZone::class;

    protected static ?string $navigationLabel = 'مناطق التوصيل';

    protected static ?string $modelLabel = 'منطقة توصيل';

    protected static ?string $pluralModelLabel = 'مناطق التوصيل';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?int $navigationSort = 3;

    protected static string|UnitEnum|null $navigationGroup = 'المبيعات والعمليات';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('اسم المنطقة')->required()->maxLength(120)
                ->unique(ignoreRecord: true)
                ->helperText('اسم المنطقة كما يراه العميل عند إتمام الشراء.'),
            TextInput::make('fee')->label('رسم التوصيل المعتمد (ر.س)')->numeric()->minValue(0)
                ->helperText('اتركه فارغًا حتى اعتماد رسم حقيقي من المؤسسة؛ المنطقة النشطة دون رسم معتمد تظهر للعميل كمنطقة معلنة لكن لا يمكن إتمام التوصيل إليها، ولا تُحسب مجانية.'),
            TextInput::make('delivery_time_text')->label('مدة التوصيل المعلنة')->maxLength(190)
                ->helperText('تُعرض للعميل قبل تأكيد الطلب متى أُدخلت (مثال الشكل: ٢–٤ أيام عمل). لا تُدخل مدة غير معتمدة.'),
            Toggle::make('free_delivery_included')->label('مشمولة في التوصيل المجاني')
                ->helperText('عند تفعيل التوصيل المجاني في إعدادات المتجر وتجاوز مجموع المنتجات الحد، يصبح توصيل هذه المنطقة مجانيًا.'),
            Toggle::make('is_active')->label('نشطة')->default(true)
                ->helperText('المنطقة النشطة تظهر للعميل في مناطق التوصيل وعند إتمام الشراء؛ غير النشطة لا تظهر ولا يمكن اختيارها (تُعامل كمنطقة قريباً ستكون متاحة).'),
            TextInput::make('sort_order')->label('ترتيب العرض')->numeric()->minValue(0)->default(0),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return TableDefaults::apply($table, 'لا توجد مناطق توصيل بعد', 'أضف مناطق التوصيل المعتمدة؛ المنطقة النشطة دون رسم معتمد تظهر للعميل معلنة لكن لا يمكن إتمام التوصيل إليها.', 'heroicon-o-truck', 'ابحث باسم المنطقة…')->columns([
            TextColumn::make('name')->label('المنطقة')->searchable()->sortable(),
            TextColumn::make('fee')->label('رسم التوصيل')->money('SAR')
                ->placeholder('لا رسم معتمد — معلنة، الإتمام محجوب'),
            TextColumn::make('delivery_time_text')->label('مدة التوصيل')->placeholder('غير معلنة')->visibleFrom('md'),
            IconColumn::make('free_delivery_included')->label('مشمولة بالمجاني')->boolean()->visibleFrom('lg'),
            TextColumn::make('is_active')->label('الحالة')->badge()
                ->formatStateUsing(fn ($state) => $state ? 'نشطة — تظهر للعميل' : 'غير نشطة — قريباً')
                ->color(fn ($state) => $state ? 'success' : 'gray'),
            TextColumn::make('sort_order')->label('الترتيب')->sortable()->visibleFrom('md'),
        ])->filters([
            TernaryFilter::make('is_active')->label('نشطة'),
            TernaryFilter::make('free_delivery_included')->label('مشمولة بالتوصيل المجاني'),
        ])->recordActions([
            EditAction::make()->label('تعديل')->icon('heroicon-o-pencil-square'),
            DeleteAction::make()->label('حذف')->icon('heroicon-o-trash'),
        ])->toolbarActions([
            BulkActionGroup::make([DeleteBulkAction::make()->label('حذف المحدد')]),
        ])->defaultSort('sort_order');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeliveryZones::route('/'),
            'create' => CreateDeliveryZone::route('/create'),
            'edit' => EditDeliveryZone::route('/{record}/edit'),
        ];
    }
}

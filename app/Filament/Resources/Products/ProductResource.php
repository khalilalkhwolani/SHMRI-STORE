<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\ImagesRelationManager;
use App\Models\Product;
use App\Services\InventoryService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $navigationLabel = 'المنتجات';

    protected static ?string $modelLabel = 'منتج';

    protected static ?string $pluralModelLabel = 'المنتجات';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|\UnitEnum|null $navigationGroup = 'الكتالوج';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('اسم المنتج')->required()->maxLength(180),
            TextInput::make('slug')->label('الرابط المختصر')->required()->maxLength(190)->unique(ignoreRecord: true),
            TextInput::make('sku')->label('رمز المنتج SKU')->required()->maxLength(80)->unique(ignoreRecord: true)->helperText('كل SKU له رصيد مخزون مستقل. لا تنشئ منتجات متعددة لنفس البضاعة المشتركة بوحدات مختلفة (حبة/كرتون) دون مراجعة، حتى لا تتكرر الأرصدة.'),
            Select::make('category_id')->label('التصنيف')->relationship('category', 'name')->searchable()->preload(),
            Textarea::make('short_description')->label('وصف مختصر')->rows(2)->maxLength(300),
            Textarea::make('description')->label('الوصف')->rows(5),
            KeyValue::make('specifications')->label('المواصفات')->keyLabel('المواصفة')->valueLabel('القيمة'),
            TextInput::make('unit_label')->label('وحدة البيع')->required()->default('قطعة')->maxLength(50)->helperText('وحدة بيع واحدة لهذا المنتج (مثال: كرتون، ربطة، قطعة). وحدة غير معتمدة مثل «حسب الاستفسار» تمنع الشراء المباشر.'),
            TextInput::make('size_label')->label('المقاس')->maxLength(80)->helperText('اتركه فارغًا إن لم ينطبق.'),
            TextInput::make('color_label')->label('اللون')->maxLength(80)->helperText('اتركه فارغًا إن لم ينطبق.'),
            TextInput::make('pack_quantity')->label('عدد القطع بالعبوة')->numeric()->integer()->minValue(1)->helperText('اتركه فارغًا إن لم ينطبق؛ لا تُفترض قيمة.'),
            TextInput::make('price_unit_label')->label('وحدة السعر')->maxLength(50)->helperText('مثال: لكل كرتون. فارغ = وحدة البيع نفسها.'),
            TextInput::make('min_order_quantity')->label('الحد الأدنى للطلب')->numeric()->integer()->minValue(1)->helperText('فارغ = غير مفعّل. يُفرض في السلة وإتمام الطلب.'),
            TextInput::make('order_multiple')->label('مضاعفات الطلب')->numeric()->integer()->minValue(1)->helperText('فارغ = غير مفعّل. مثال: 6 يعني الكمية 6 أو 12 أو 18.'),
            Toggle::make('stock_tracked')->label('المخزون معروف ومتتبَّع')->default(true)->helperText('أوقفه إن كان الرصيد غير معروف؛ عندها لا يُشترى المنتج مباشرة حتى يُسجَّل رصيد معروف.'),
            Select::make('price_type')->label('طريقة عرض السعر')->options(['inquiry' => 'استفسار عن السعر', 'fixed' => 'سعر محدد'])->required()->default('inquiry')->live(),
            TextInput::make('price')->label('السعر (ريال سعودي)')->numeric()->minValue(0)->visible(fn (Get $get): bool => $get('price_type') === 'fixed')->required(fn (Get $get): bool => $get('price_type') === 'fixed'),
            TextInput::make('stock_quantity')->label('الرصيد الحالي')->disabled()->dehydrated(false)->helperText('يتم تعديل المخزون من إجراء حركة المخزون في جدول المنتجات.'),
            TextInput::make('low_stock_threshold')->label('حد التنبيه')->numeric()->minValue(0)->default(5)->required(),
            FileUpload::make('image_path')->label('الصورة الرئيسية')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])->disk('public')->directory('products')->imageEditor()->maxSize(5120)->helperText('صور إضافية من قسم «معرض الصور» أسفل صفحة التحرير (رفع متعدد، ترتيب، تعيين رئيسية).'),
            Select::make('status')->label('حالة النشر')->options(['draft' => 'مسودة', 'published' => 'منشور', 'archived' => 'مؤرشف'])->required()->default('draft'),
            Toggle::make('is_featured')->label('منتج مميز')->default(false),
            TextInput::make('meta_title')->label('عنوان محركات البحث')->maxLength(180),
            Textarea::make('meta_description')->label('وصف محركات البحث')->rows(2)->maxLength(300),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('image_path')->label('الصورة')->disk('public')->square(),
                TextColumn::make('name')->label('المنتج')->searchable()->sortable(),
                TextColumn::make('sku')->label('SKU')->searchable(),
                TextColumn::make('category.name')->label('التصنيف')->placeholder('بدون تصنيف'),
                TextColumn::make('price')->label('السعر')->formatStateUsing(fn ($state, Product $record) => $record->price_type === 'fixed' && $state !== null ? number_format((float) $state, 2).' ر.س' : 'استفسار'),
                TextColumn::make('stock_quantity')->label('المخزون')->sortable()
                    ->formatStateUsing(fn ($state, Product $record) => $record->stock_tracked ? $state : 'غير معروف'),
                TextColumn::make('is_presentation')->label('النطاق')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'نسخة عرض' : 'مؤسسة')
                    ->color(fn ($state) => $state ? 'warning' : 'success'),
                TextColumn::make('is_purchasable')->label('قابل للشراء')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'نعم' : 'لا')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
                TextColumn::make('status')->label('النشر')->badge()->formatStateUsing(fn (string $state) => match ($state) {
                    'published' => 'منشور', 'archived' => 'مؤرشف', default => 'مسودة'
                }),
                TextColumn::make('images_count')->label('صور المعرض')->counts('images'),
                IconColumn::make('is_featured')->label('مميز')->boolean(),
            ])
            ->filters([
                SelectFilter::make('status')->label('حالة النشر')->options(['draft' => 'مسودة', 'published' => 'منشور', 'archived' => 'مؤرشف']),
                SelectFilter::make('category')->label('التصنيف')->relationship('category', 'name'),
                SelectFilter::make('is_presentation')->label('النطاق')->options([0 => 'منتجات المؤسسة', 1 => 'نسخ العرض']),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                Action::make('publish')
                    ->authorize('update')
                    ->label('نشر')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Product $record): bool => $record->status !== 'published')
                    ->requiresConfirmation()
                    ->action(function (Product $record): void {
                        if ($record->category && ! $record->category->is_active) {
                            $record->category->update(['is_active' => true]);
                        }
                        $record->update([
                            'status' => 'published',
                            'published_at' => $record->published_at ?? now(),
                        ]);
                        Notification::make()->success()->title('تم نشر المنتج في المتجر')->send();
                    }),
                Action::make('unpublish')
                    ->authorize('update')
                    ->label('إرجاع للمسودة')
                    ->icon('heroicon-o-eye-slash')
                    ->color('gray')
                    ->visible(fn (Product $record): bool => $record->status === 'published')
                    ->requiresConfirmation()
                    ->action(function (Product $record): void {
                        $record->update(['status' => 'draft']);
                        Notification::make()->success()->title('تم إرجاع المنتج إلى المسودة')->send();
                    }),
                Action::make('adjustStock')
                    ->authorize('adjustStock')
                    ->label('حركة مخزون')
                    ->icon('heroicon-o-arrows-up-down')
                    ->color('success')
                    ->schema([
                        TextInput::make('quantity_delta')->label('التغيير (+ إضافة / - خصم)')->numeric()->rules(['integer'])->required()->helperText('أدخل رقمًا موجبًا للإضافة أو سالبًا للخصم.'),
                        Textarea::make('note')->label('سبب الحركة')->required()->maxLength(1000),
                    ])
                    ->action(function (Product $record, array $data): void {
                        app(InventoryService::class)->adjust($record, (int) $data['quantity_delta'], auth()->id(), $data['note']);
                    })
                    ->requiresConfirmation(),
                DeleteAction::make()->label('أرشفة'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publishSelected')
                        ->label('نشر المحدد')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function ($records): void {
                            foreach ($records as $record) {
                                if (! auth()->user()?->can('update', $record)) {
                                    continue;
                                }
                                if ($record->category && ! $record->category->is_active) {
                                    $record->category->update(['is_active' => true]);
                                }
                                $record->update([
                                    'status' => 'published',
                                    'published_at' => $record->published_at ?? now(),
                                ]);
                            }
                            Notification::make()->success()->title('تم نشر المنتجات المحددة')->send();
                        }),
                    DeleteBulkAction::make()->label('أرشفة المحدد'),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [ImagesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}

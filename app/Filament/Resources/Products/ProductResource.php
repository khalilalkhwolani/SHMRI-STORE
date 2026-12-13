<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\ImagesRelationManager;
use App\Filament\Support\TableDefaults;
use App\Models\Product;
use App\Services\InventoryService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $navigationLabel = 'المنتجات';

    protected static ?string $modelLabel = 'منتج';

    protected static ?string $pluralModelLabel = 'المنتجات';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|\UnitEnum|null $navigationGroup = 'المنتجات والمخزون';

    /**
     * Publish exactly as the table action always did: activate the
     * category so the product is reachable, stamp published_at once.
     */
    public static function publishProduct(Product $record): void
    {
        if ($record->category && ! $record->category->is_active) {
            $record->category->update(['is_active' => true]);
        }
        $record->update([
            'status' => 'published',
            'published_at' => $record->published_at ?? now(),
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('أقسام المنتج')
                ->persistTab()
                ->columnSpanFull()
                ->tabs([
                    Tab::make('المعلومات الأساسية')
                        ->icon('heroicon-o-information-circle')
                        ->schema([
                            TextInput::make('name')->label('اسم المنتج')->required()->maxLength(180)
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (Set $set, Get $get, ?string $state, string $operation): void {
                                    // Auto-slug only while creating or while the
                                    // slug is still empty: never rewrite a live
                                    // product URL behind the editor's back.
                                    if ($operation === 'create' || blank($get('slug'))) {
                                        $set('slug', Str::slug((string) $state));
                                    }
                                })
                                ->columnSpan(2),
                            Select::make('category_id')->label('التصنيف')
                                ->relationship('category', 'name')->searchable()->preload()
                                ->placeholder('بدون تصنيف'),
                            TextInput::make('sku')->label('رمز المنتج SKU')->required()->maxLength(80)
                                ->unique(ignoreRecord: true)
                                ->hintIcon('heroicon-o-question-mark-circle', 'كل SKU له رصيد مخزون مستقل. لا تنشئ منتجات متعددة لنفس البضاعة المشتركة بوحدات مختلفة (حبة/كرتون) دون مراجعة، حتى لا تتكرر الأرصدة.'),
                            Textarea::make('short_description')->label('وصف مختصر')->rows(2)->maxLength(300)
                                ->helperText('يظهر في بطاقة المنتج ونتائج البحث.')->columnSpanFull(),
                            Textarea::make('description')->label('الوصف الكامل')->rows(5)->columnSpanFull(),
                        ])->columns(2),
                    Tab::make('الصور والمعرض')
                        ->icon('heroicon-o-photo')
                        ->schema([
                            FileUpload::make('image_path')->label('الصورة الرئيسية')->image()
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                                ->disk('public')->directory('products')->imageEditor()->maxSize(5120)
                                ->helperText('الصورة التي تظهر في بطاقة المنتج وصفحة المنتج أولًا. الصور الإضافية تُدار من «معرض الصور» أسفل صفحة التحرير: رفع متعدد، ترتيب، وتعيين أي صورة كرئيسية.')
                                ->columnSpanFull(),
                            Callout::make('معرض الصور')
                                ->description('بعد حفظ المنتج يظهر قسم «معرض الصور» أسفل هذه الصفحة لإضافة صور إضافية وترتيبها وتعيين الرئيسية منها.')
                                ->icon('heroicon-o-rectangle-stack')
                                ->columnSpanFull(),
                        ]),
                    Tab::make('المواصفات والمقاسات والتعبئة')
                        ->icon('heroicon-o-list-bullet')
                        ->schema([
                            TextInput::make('size_label')->label('المقاس')->maxLength(80)
                                ->placeholder('اتركه فارغًا إن لم ينطبق'),
                            TextInput::make('color_label')->label('اللون')->maxLength(80)
                                ->placeholder('اتركه فارغًا إن لم ينطبق'),
                            TextInput::make('pack_quantity')->label('عدد القطع بالعبوة')
                                ->numeric()->integer()->minValue(1)
                                ->hintIcon('heroicon-o-question-mark-circle', 'اتركه فارغًا إن لم ينطبق؛ لا تُفترض قيمة.'),
                            KeyValue::make('specifications')->label('مواصفات إضافية')
                                ->keyLabel('المواصفة')->valueLabel('القيمة')
                                ->addActionLabel('إضافة مواصفة')
                                ->columnSpanFull(),
                        ])->columns(3),
                    Tab::make('التسعير ووحدة البيع')
                        ->icon('heroicon-o-banknotes')
                        ->schema([
                            Select::make('price_type')->label('طريقة عرض السعر')
                                ->options(['inquiry' => 'استفسار عن السعر', 'fixed' => 'سعر محدد'])
                                ->required()->default('inquiry')->live()
                                ->hintIcon('heroicon-o-question-mark-circle', '«استفسار» يعرض زر استفسار بدل الشراء المباشر. لا تُدخل سعرًا غير معتمد من المؤسسة.'),
                            TextInput::make('price')->label('السعر (ريال سعودي)')->numeric()->minValue(0)
                                ->visible(fn (Get $get): bool => $get('price_type') === 'fixed')
                                ->required(fn (Get $get): bool => $get('price_type') === 'fixed'),
                            TextInput::make('unit_label')->label('وحدة البيع')->required()->default('قطعة')->maxLength(50)
                                ->hintIcon('heroicon-o-question-mark-circle', 'وحدة بيع واحدة لهذا المنتج (مثال: كرتون، ربطة، قطعة). وحدة غير معتمدة مثل «حسب الاستفسار» تمنع الشراء المباشر.'),
                            TextInput::make('price_unit_label')->label('وحدة السعر')->maxLength(50)
                                ->placeholder('فارغ = وحدة البيع نفسها')
                                ->hintIcon('heroicon-o-question-mark-circle', 'مثال: لكل كرتون.'),
                            TextInput::make('min_order_quantity')->label('الحد الأدنى للطلب')
                                ->numeric()->integer()->minValue(1)
                                ->hintIcon('heroicon-o-question-mark-circle', 'فارغ = غير مفعّل. يُفرض في السلة وإتمام الطلب.'),
                            TextInput::make('order_multiple')->label('مضاعفات الطلب')
                                ->numeric()->integer()->minValue(1)
                                ->hintIcon('heroicon-o-question-mark-circle', 'فارغ = غير مفعّل. مثال: 6 يعني الكمية 6 أو 12 أو 18.'),
                            Callout::make('وحدات بيع متعددة (جملة / تجزئة)')
                                ->description('المخزون واحد مشترك بوحدة التجزئة الأساسية أعلاه. كل وحدة بيع لها سعرها ومعامل تحويلها للوحدة الأساسية (مثال: كرتون يحتوي 20 ربطة = معامل 20). وحدة بلا سعر معتمد أو بلا معامل تحويل أو بانتظار اعتماد المؤسسة لا تُباع أبدًا. اترك القائمة فارغة لمنتج بوحدة واحدة كالسابق.')
                                ->icon('heroicon-o-scale')
                                ->columnSpanFull(),
                            Repeater::make('saleUnits')->label('وحدات البيع')
                                ->relationship()
                                ->orderColumn('sort_order')
                                ->addActionLabel('إضافة وحدة بيع')
                                ->defaultItems(0)
                                ->itemLabel(fn (array $state): ?string => $state['name'] ?? 'وحدة بيع')
                                ->collapsible()
                                ->schema([
                                    TextInput::make('name')->label('اسم الوحدة')->required()->maxLength(80)
                                        ->placeholder('كرتون / ربطة / حبة'),
                                    Select::make('kind')->label('النوع')
                                        ->options(['wholesale' => 'جملة', 'retail' => 'تجزئة'])
                                        ->placeholder('بدون تصنيف'),
                                    TextInput::make('price')->label('السعر المعتمد (ر.س)')
                                        ->numeric()->minValue(0)
                                        ->helperText('فارغ = غير معتمد، لا تُباع.'),
                                    TextInput::make('conversion_factor')->label('معامل التحويل للوحدة الأساسية')
                                        ->numeric()->integer()->minValue(1)
                                        ->helperText('كم وحدة أساسية داخل هذه الوحدة؟ فارغ = غير معتمد، لا تُباع.'),
                                    TextInput::make('contains_label')->label('ما تحتويه (للعرض)')
                                        ->maxLength(120)->placeholder('20 ربطة'),
                                    TextInput::make('min_order_quantity')->label('الحد الأدنى للطلب بهذه الوحدة')
                                        ->numeric()->integer()->minValue(1),
                                    TextInput::make('order_multiple')->label('مضاعفات الطلب بهذه الوحدة')
                                        ->numeric()->integer()->minValue(1),
                                    Toggle::make('is_available')->label('متاحة للبيع')->default(true),
                                    Toggle::make('is_default')->label('الوحدة الافتراضية')->default(false),
                                    Toggle::make('pending_approval')->label('بانتظار اعتماد المؤسسة')
                                        ->helperText('فعّله للأسعار/المعاملات المستخرجة من ملف؛ لا تُباع حتى تعتمدها المؤسسة وتوقفه.')
                                        ->default(false),
                                ])->columns(3)->columnSpanFull(),
                        ])->columns(2),
                    Tab::make('المخزون والتوفر')
                        ->icon('heroicon-o-archive-box')
                        ->schema([
                            Toggle::make('stock_tracked')->label('المخزون معروف ومتتبَّع')->default(true)
                                ->helperText('أوقفه إن كان الرصيد غير معروف؛ عندها لا يُشترى المنتج مباشرة حتى يُسجَّل رصيد معروف.'),
                            TextInput::make('stock_quantity')->label('الرصيد الحالي')->disabled()->dehydrated(false)
                                ->helperText('للاطّلاع فقط؛ تعديل المخزون من إجراء «حركة مخزون» في جدول المنتجات حتى تُسجَّل كل حركة.'),
                            TextInput::make('reserved_quantity')->label('المحجوز لطلبات قائمة')->disabled()->dehydrated(false)
                                ->helperText('المتاح للبيع = الرصيد الحالي − المحجوز.'),
                            TextInput::make('low_stock_threshold')->label('حد التنبيه بانخفاض المخزون')
                                ->numeric()->minValue(0)->default(5)->required(),
                        ])->columns(2),
                    Tab::make('النشر والظهور وSEO')
                        ->icon('heroicon-o-globe-alt')
                        ->schema([
                            Select::make('status')->label('حالة النشر')
                                ->options(['draft' => 'مسودة — غير ظاهر للعملاء', 'published' => 'منشور — ظاهر في المتجر', 'archived' => 'مؤرشف — مخفي ومحفوظ'])
                                ->required()->default('draft')->live()
                                ->helperText('النشر من زر «حفظ ونشر» أعلى الصفحة يحفظ التعديلات أولًا ثم ينشر.'),
                            Toggle::make('is_featured')->label('منتج مميز')->default(false)
                                ->helperText('يظهر في قسم المنتجات المميزة بالصفحة الرئيسية.'),
                            TextInput::make('slug')->label('الرابط المختصر')->required()->maxLength(190)
                                ->unique(ignoreRecord: true)
                                ->prefix('/products/')
                                ->hintIcon('heroicon-o-question-mark-circle', 'يُولَّد تلقائيًا من الاسم عند الإنشاء ويمكن تعديله. تغيير رابط منتج منشور يكسر الروابط المنشورة الحالية.')
                                ->columnSpan(2),
                            TextInput::make('meta_title')->label('عنوان محركات البحث')->maxLength(180)
                                ->placeholder('فارغ = اسم المنتج'),
                            Textarea::make('meta_description')->label('وصف محركات البحث')->rows(2)->maxLength(300)
                                ->placeholder('فارغ = الوصف المختصر'),
                        ])->columns(2),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return TableDefaults::apply(
            $table,
            'لا توجد منتجات بعد',
            'أضف أول منتج من زر «إضافة منتج»، أو غيّر البحث والفلاتر إن كنت تبحث عن منتج موجود.',
            'heroicon-o-cube',
            'ابحث بالاسم أو SKU…',
        )
            ->columns([
                ImageColumn::make('image_path')->label('الصورة')->disk('public')->square()
                    ->defaultImageUrl(fn (): ?string => null)->visibleFrom('md'),
                TextColumn::make('name')->label('المنتج')->searchable()->sortable()->wrap()
                    ->description(fn (Product $record): string => $record->sku
                        .($record->category ? ' · '.$record->category->name : ' · بدون تصنيف')),
                TextColumn::make('price')->label('السعر')->sortable()
                    ->formatStateUsing(fn ($state, Product $record) => $record->price_type === 'fixed' && $state !== null
                        ? number_format((float) $state, 2).' ر.س / '.$record->unit_label
                        : 'استفسار'),
                TextColumn::make('stock_quantity')->label('المخزون')->sortable()->visibleFrom('md')
                    ->formatStateUsing(fn ($state, Product $record) => $record->stock_tracked
                        ? $state.($record->reserved_quantity > 0 ? ' (متاح '.$record->available_quantity.')' : '')
                        : 'غير معروف')
                    ->color(fn (Product $record): ?string => ! $record->stock_tracked
                        ? 'gray'
                        : ($record->available_quantity <= 0 ? 'danger' : ($record->available_quantity <= $record->low_stock_threshold ? 'warning' : null)))
                    ->weight(fn (Product $record): ?string => $record->stock_tracked && $record->available_quantity <= $record->low_stock_threshold ? 'bold' : null),
                TextColumn::make('status')->label('النشر')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'published' => 'منشور', 'archived' => 'مؤرشف', default => 'مسودة',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'published' => 'success', 'archived' => 'danger', default => 'gray',
                    }),
                TextColumn::make('is_purchasable')->label('قابل للشراء')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'نعم' : 'لا')
                    ->color(fn ($state) => $state ? 'success' : 'gray')
                    ->visibleFrom('lg'),
                TextColumn::make('sale_units_count')->label('وحدات البيع')->counts('saleUnits')
                    ->visibleFrom('lg')->toggleable(),
                TextColumn::make('images_count')->label('صور المعرض')->counts('images')
                    ->visibleFrom('xl')->toggleable(),
                IconColumn::make('is_featured')->label('مميز')->boolean()->visibleFrom('lg'),
                TextColumn::make('is_presentation')->label('النطاق')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'نسخة عرض' : 'مؤسسة')
                    ->color(fn ($state) => $state ? 'warning' : 'success')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label('آخر تحديث')->dateTime('Y-m-d H:i')->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('حالة النشر')
                    ->options(['draft' => 'مسودة', 'published' => 'منشور', 'archived' => 'مؤرشف']),
                SelectFilter::make('category')->label('التصنيف')->relationship('category', 'name')->searchable()->preload(),
                SelectFilter::make('price_type')->label('طريقة السعر')
                    ->options(['inquiry' => 'استفسار عن السعر', 'fixed' => 'سعر محدد']),
                TernaryFilter::make('is_featured')->label('منتج مميز'),
                TernaryFilter::make('stock_tracked')->label('المخزون متتبَّع'),
                SelectFilter::make('is_presentation')->label('النطاق')
                    ->options([0 => 'منتجات المؤسسة', 1 => 'نسخ العرض']),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل')->icon('heroicon-o-pencil-square'),
                ActionGroup::make([
                    Action::make('publish')
                        ->authorize('update')
                        ->label('نشر')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->visible(fn (Product $record): bool => $record->status !== 'published')
                        ->requiresConfirmation()
                        ->action(function (Product $record): void {
                            self::publishProduct($record);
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
                    DeleteAction::make()->label('أرشفة')->icon('heroicon-o-archive-box'),
                ])->label('إجراءات')->icon('heroicon-o-ellipsis-vertical')->button(),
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
                                self::publishProduct($record);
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

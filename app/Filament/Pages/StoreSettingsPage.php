<?php

namespace App\Filament\Pages;

use App\Models\StoreSetting;
use App\Services\StoreSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * Store settings managed by owner/admin. Values persist in store_settings
 * and override config/store.php defaults. Contact values are merchant data:
 * leave empty until verified — never invent official details.
 */
class StoreSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'إعدادات المتجر';

    protected static ?string $title = 'إعدادات المتجر';

    protected static ?int $navigationSort = 3;

    protected static string|UnitEnum|null $navigationGroup = 'الإدارة';

    protected static ?string $slug = 'store-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && Gate::forUser($user)->allows('viewAny', StoreSetting::class);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->form->fill(app(StoreSettings::class)->all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('هوية المتجر')
                    ->icon('heroicon-o-building-storefront')
                    ->description('الاسم والعملة والمنطقة الزمنية كما تظهر للعملاء.')->schema([
                        TextInput::make('store_name')->label('اسم المتجر')->required()->maxLength(120),
                        TextInput::make('english_name')->label('الاسم بالإنجليزية')->maxLength(120),
                        TextInput::make('legal_name')->label('الاسم النظامي (اختياري)')
                            ->maxLength(190)
                            ->helperText('اتركه فارغًا حتى يتوفر الاسم النظامي المعتمد من المؤسسة.'),
                        TextInput::make('currency')->label('العملة')->required()->maxLength(3)->default('SAR'),
                        TextInput::make('timezone')->label('المنطقة الزمنية')->required()->maxLength(60)->default('Asia/Riyadh'),
                    ])->columns(2),
                Section::make('خط المتجر')
                    ->icon('heroicon-o-language')->schema([
                        View::make('filament.font-preview'),
                        Radio::make('store_font')->label('خط المتجر')
                            ->options(collect(StoreSettings::FONTS)->map(fn (array $font): string => $font['label'])->all())
                            ->descriptions(collect(StoreSettings::FONTS)->map(fn (): string => 'مستلزمات أعمالك، في مكان واحد — توصيل مجاني فوق 500 ر.س')->all())
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?string $state): void {
                                if ($state === null || ! isset(StoreSettings::FONTS[$state])) {
                                    return;
                                }
                                app(StoreSettings::class)->update(['store_font' => $state], auth()->user());
                                Notification::make()->success()
                                    ->title('تم تطبيق خط «'.StoreSettings::FONTS[$state]['label'].'» على المتجر كاملاً')
                                    ->send();
                            })
                            ->helperText('اختر خطًا واحدًا فيُطبَّق فورًا على المتجر كاملاً دون إعادة بناء. شكل كل خط ظاهر أعلاه بخطه نفسه قبل الاختيار.'),
                    ]),
                Section::make('وضع التشغيل')
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->description('الوضع الآمن الحالي: كتالوج + استفسارات. البيع المباشر محجوب خادميًا حتى بوابة الامتثال.')->schema([
                        Select::make('mode')->label('الوضع')->required()->options([
                            'catalog' => 'كتالوج فقط (عرض دون استفسارات)',
                            'inquiry' => 'كتالوج + استفسارات (الوضع الآمن الحالي)',
                            'sales' => 'بيع مباشر (يحتاج تفعيل البيع أدناه وبوابة الامتثال)',
                        ])->helperText('البيع المباشر لا يُفعَّل في الإنتاج قبل اعتماد بيانات المؤسسة وبوابة الامتثال.'),
                        Toggle::make('sales_enabled')->label('تفعيل البيع المباشر')
                            ->helperText('قيمة آمنة افتراضيًا: معطّل. التفعيل في الإنتاج محجوب خادميًا حتى بوابة الامتثال.'),
                    ]),
                Section::make('بيانات التواصل الرسمية')
                    ->icon('heroicon-o-phone')
                    ->description('بيانات مؤسسة معتمدة فقط؛ اتركها فارغة إن لم تتوفر.')->schema([
                        TextInput::make('contact_phone')->label('الهاتف الرسمي')->tel()->maxLength(30)
                            ->helperText('بيانات المؤسسة المعتمدة فقط؛ اتركها فارغة إن لم تتوفر. لا تُدخل بيانات غير معتمدة هنا.'),
                        TextInput::make('contact_email')->label('البريد الرسمي')->email()->maxLength(190),
                        TextInput::make('contact_address')->label('العنوان الرسمي')->maxLength(300),
                    ])->columns(2),

                Section::make('التجارة: الاستلام والتوصيل والشحن (بنية معلقة حتى اعتماد المؤسسة)')
                    ->icon('heroicon-o-truck')
                    ->description('مناطق التوصيل ورسومها ومددها تُدار من صفحة «مناطق التوصيل».')->schema([
                        Toggle::make('pickup_enabled')->label('تفعيل الاستلام من المتجر'),
                        Toggle::make('delivery_enabled')->label('تفعيل التوصيل'),
                        TextInput::make('delivery_fee')->label('رسم توصيل ثابت معتمد (ر.س)')->numeric()->minValue(0)
                            ->helperText('يُستخدم فقط عند عدم وجود مناطق توصيل. مناطق التوصيل ورسومها ومددها تُدار من صفحة «مناطق التوصيل» في اللوحة. اتركه فارغًا حتى اعتماد رسم حقيقي؛ غياب رسم معتمد لا يعني توصيلًا مجانيًا.'),
                        Toggle::make('free_delivery_enabled')->label('تفعيل التوصيل المجاني فوق حد')
                            ->helperText('يُحتسب على مجموع المنتجات قبل رسوم التوصيل والضريبة، وللمناطق المحددة كمشمولة فقط.'),
                        TextInput::make('free_delivery_threshold')->label('حد التوصيل المجاني (ر.س)')->numeric()->minValue(0)
                            ->helperText('المجاني لما يزيد على الحد صرامةً: عند الحد بالضبط يُدفع الرسم.'),
                        TextInput::make('delivery_time_text')->label('مدة التوصيل المعلنة')->maxLength(190)
                            ->helperText('تُعرض للعميل قبل إتمام الشراء متى أُدخلت.'),
                        TextInput::make('minimum_order_amount')->label('الحد الأدنى للطلب (ر.س)')->numeric()->minValue(0),
                        TextInput::make('reservation_expiry_minutes')->label('مهلة انتهاء حجز المخزون (دقيقة)')->numeric()->minValue(1)->required(),
                        TextInput::make('guest_token_expiry_days')->label('صلاحية رمز تتبع الضيف (يوم)')->numeric()->minValue(1)->required(),
                        TextInput::make('cart_max_quantity')->label('الحد الأقصى لكمية البند في السلة')->numeric()->minValue(1)->required(),
                    ])->columns(2),
                Section::make('التجارة: الدفع (لا طريقة إنتاجية مفعلة افتراضيًا)')
                    ->icon('heroicon-o-credit-card')->schema([
                        Toggle::make('cod_enabled')->label('الدفع عند الاستلام')
                            ->helperText('قرار تجاري للمؤسسة؛ لا يُفعَّل إلا باعتمادها.'),
                        Toggle::make('bank_transfer_enabled')->label('التحويل البنكي')
                            ->helperText('قرار تجاري للمؤسسة؛ يتطلب بيانات حساب معتمدة في التعليمات.'),
                        Textarea::make('bank_transfer_instructions')->label('تعليمات التحويل البنكي المعتمدة')->rows(3),
                        Toggle::make('fake_payment_enabled')->label('مزود دفع للاختبار الداخلي')
                            ->helperText('لا يظهر للعميل في إتمام الشراء إطلاقًا؛ الدفع الإلكتروني للعميل يتطلب مزودًا حقيقيًا معتمدًا من المؤسسة.'),
                    ])->columns(2),
                Section::make('الضريبة والفوترة (معلقة حتى بيانات المؤسسة وZATCA)')
                    ->icon('heroicon-o-receipt-percent')->schema([
                        Toggle::make('tax_enabled')->label('تفعيل الضريبة')
                            ->helperText('لا يُفعَّل دون نسبة وبيانات ضريبية معتمدة من المؤسسة.'),
                        TextInput::make('tax_rate_percent')->label('نسبة الضريبة %')->numeric()->minValue(0)->maxValue(100),
                        Toggle::make('prices_include_tax')->label('الأسعار شاملة الضريبة'),
                        TextInput::make('commercial_registration')->label('رقم السجل التجاري (معلق)')->maxLength(30)
                            ->helperText('بيانات مؤسسة معتمدة فقط؛ اتركه فارغًا حتى الاعتماد.'),
                        TextInput::make('tax_number')->label('الرقم الضريبي (معلق)')->maxLength(30),
                        TextInput::make('invoice_address')->label('عنوان الفوترة (معلق)')->maxLength(300),
                    ])->columns(2),
                Section::make('السياسات والإشعارات')
                    ->icon('heroicon-o-document-text')->schema([
                        Textarea::make('checkout_policy_text')->label('نص موافقة العميل عند إتمام الشراء')->rows(3)
                            ->helperText('يُحفظ مع كل طلب كما عُرض. سياسات الإلغاء/الاسترجاع/الخصوصية تُحرر كصفحات محتوى منشورة.'),
                        TextInput::make('admin_notification_email')->label('بريد إشعارات الطلبات للإدارة')->email()->maxLength(190)
                            ->helperText('تطويريًا تُرسل عبر قناة البريد المهيأة (log/array)؛ لا إرسال حقيقي دون مزود معتمد.'),
                    ])->columns(2),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('حفظ الإعدادات')->icon('heroicon-o-check')->submit('save')->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();

        app(StoreSettings::class)->update($data, auth()->user());

        $this->form->fill(app(StoreSettings::class)->all());

        Notification::make()->success()->title('تم حفظ إعدادات المتجر')->send();
    }
}

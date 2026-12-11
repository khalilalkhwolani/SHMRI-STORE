<?php

namespace App\Filament\Pages;

use App\Models\StoreSetting;
use App\Services\StoreSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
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

    protected static ?int $navigationSort = 11;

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
                Section::make('هوية المتجر')->schema([
                    TextInput::make('store_name')->label('اسم المتجر')->required()->maxLength(120),
                    TextInput::make('english_name')->label('الاسم بالإنجليزية')->maxLength(120),
                    TextInput::make('legal_name')->label('الاسم النظامي (اختياري)')
                        ->maxLength(190)
                        ->helperText('اتركه فارغًا حتى يتوفر الاسم النظامي المعتمد من المؤسسة.'),
                    TextInput::make('currency')->label('العملة')->required()->maxLength(3)->default('SAR'),
                    TextInput::make('timezone')->label('المنطقة الزمنية')->required()->maxLength(60)->default('Asia/Riyadh'),
                ])->columns(2),
                Section::make('وضع التشغيل')->schema([
                    Select::make('mode')->label('الوضع')->required()->options([
                        'catalog' => 'كتالوج فقط (عرض دون استفسارات)',
                        'inquiry' => 'كتالوج + استفسارات (الوضع الآمن الحالي)',
                        'sales' => 'بيع مباشر (يحتاج تفعيل البيع أدناه وبوابة الامتثال)',
                    ])->helperText('البيع المباشر لا يُفعَّل في الإنتاج قبل اعتماد بيانات المؤسسة وبوابة الامتثال.'),
                    Toggle::make('sales_enabled')->label('تفعيل البيع المباشر')
                        ->helperText('قيمة آمنة افتراضيًا: معطّل. التفعيل في الإنتاج محجوب خادميًا حتى بوابة الامتثال.'),
                ]),
                Section::make('بيانات التواصل الرسمية')->schema([
                    TextInput::make('contact_phone')->label('الهاتف الرسمي')->tel()->maxLength(30)
                        ->helperText('بيانات المؤسسة المعتمدة فقط؛ اتركها فارغة إن لم تتوفر. لا تُدخل بيانات تجريبية هنا.'),
                    TextInput::make('contact_email')->label('البريد الرسمي')->email()->maxLength(190),
                    TextInput::make('contact_address')->label('العنوان الرسمي')->maxLength(300),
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
                        Action::make('save')->label('حفظ الإعدادات')->submit('save')->keyBindings(['mod+s']),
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

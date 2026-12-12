<?php

namespace App\Filament\Pages;

use App\Models\Order;
use App\Models\OrderPaymentRecord;
use App\Services\ReportService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Operational reports (merchant data only) with date/status filters,
 * on-screen preview and audited CSV export. Money reports are
 * owner/admin only; staff may export orders and low stock. The
 * permission is re-checked server-side in ReportService on export.
 */
class ReportsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'التقارير';

    protected static ?string $title = 'التقارير والتصدير';

    protected static ?int $navigationSort = 2;

    protected static string|UnitEnum|null $navigationGroup = 'المبيعات والعمليات';

    protected static ?string $slug = 'reports';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array{header: list<string>, rows: list<list<string|int>>}|null */
    public ?array $preview = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasAnyRole(['owner', 'admin', 'staff']);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill([
            'type' => 'orders',
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->toDateString(),
            'status' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $user = auth()->user();
        $types = array_filter(
            ReportService::TYPES,
            fn (string $type): bool => app(ReportService::class)->canExport($user, $type),
            ARRAY_FILTER_USE_KEY,
        );

        return $schema->components([
            Section::make('تصفية التقرير')
                ->icon('heroicon-o-funnel')
                ->description('بيانات المؤسسة فقط؛ بيانات العرض مستبعدة دائمًا. تقارير المبيعات والتحصيل للمالك/المشرف فقط، وكل تصدير يُسجَّل في سجل التدقيق.')
                ->schema([
                    Select::make('type')->label('نوع التقرير')->required()->options($types)->live(),
                    DatePicker::make('from')->label('من تاريخ'),
                    DatePicker::make('to')->label('إلى تاريخ'),
                    Select::make('status')->label('الحالة / النوع')
                        ->options(fn ($get): array => match ($get('type')) {
                            'collections' => OrderPaymentRecord::TYPE_LABELS,
                            'low_stock' => [],
                            default => Order::STATUS_LABELS,
                        })
                        ->placeholder('الكل'),
                ])->columns(4),
        ])->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('previewReport')
                ->footer([
                    Actions::make([
                        Action::make('preview')->label('عرض التقرير')->icon('heroicon-o-eye')->submit('previewReport'),
                        Action::make('export')->label('تصدير CSV')->icon('heroicon-o-arrow-down-tray')->color('success')
                            ->action(fn () => $this->export()),
                    ]),
                ]),
            View::make('filament.pages.reports-preview'),
        ]);
    }

    public function previewReport(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        try {
            if (! app(ReportService::class)->canExport(auth()->user(), $data['type'])) {
                throw ValidationException::withMessages(['report' => 'لا صلاحية لهذا التقرير لدورك الحالي.']);
            }
            $this->preview = app(ReportService::class)->rows($data['type'], $this->filters($data));
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('تعذر عرض التقرير')
                ->body(collect($e->errors())->flatten()->first())->send();
        }
    }

    public function export(): ?StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        try {
            $csv = app(ReportService::class)->exportCsv(auth()->user(), $data['type'], $this->filters($data));
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('تعذر التصدير')
                ->body(collect($e->errors())->flatten()->first())->send();

            return null;
        }
        $filename = 'shmri-'.$data['type'].'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{from: ?string, to: ?string, status: ?string}
     */
    private function filters(array $data): array
    {
        return [
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'status' => $data['status'] ?? null,
        ];
    }
}

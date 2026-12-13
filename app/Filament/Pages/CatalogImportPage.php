<?php

namespace App\Filament\Pages;

use App\Models\Product;
use App\Services\CatalogFileImporter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/**
 * Catalog import from the institution's Excel/CSV file, on top of
 * CatalogFileImporter (the single import engine; the CLI command uses
 * the same service). Two explicit steps: check the file first (dry-run,
 * zero writes, full row report), then a separate execute action that
 * only works for the exact file that was checked — the checked copy is
 * kept on the private disk under an opaque token, bound by its SHA-256
 * fingerprint, and deleted as soon as execution finishes. New products
 * are drafts with sale units pending institution approval; existing
 * products are never overwritten, and re-importing is idempotent.
 *
 * Permission is the product-management permission itself
 * (ProductPolicy::create), re-checked server-side on every action.
 */
class CatalogImportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-arrow-up';

    protected static ?string $navigationLabel = 'استيراد الكتالوج';

    protected static ?string $title = 'استيراد الكتالوج من ملف';

    protected static ?int $navigationSort = 2;

    protected static string|UnitEnum|null $navigationGroup = 'المنتجات والمخزون';

    protected static ?string $slug = 'catalog-import';

    private const MAX_FILE_KB = 10240;

    /** @var list<string> */
    private const EXTENSIONS = ['xlsx', 'csv'];

    private const TEMP_DIRECTORY = 'catalog-imports';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null Dry-run report of the checked file. */
    public ?array $preview = null;

    /** @var array<string, mixed>|null Report of the executed import. */
    public ?array $result = null;

    public ?string $previewFileName = null;

    /** Opaque token naming the checked copy on the private disk. */
    public ?string $previewToken = null;

    public ?string $previewHash = null;

    public ?string $previewExtension = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('create', Product::class);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill();
        $this->pruneStaleTempFiles();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('ملف الكتالوج')
                ->icon('heroicon-o-document-arrow-up')
                ->description('ارفع ملف Excel ‏(xlsx) أو CSV بأعمدة المؤسسة: التصنيف، الصورة، اسم المنتج، وحدة البيع جملة، وحدة البيع للتجزئة، سعر الوحدة جملة، سعر الوحدة تجزئة. الخطوة الأولى فحص الملف وعرض نتيجة كل صف دون أي كتابة، ثم التنفيذ بزر منفصل. المنتجات الجديدة تُنشأ مسودات ووحدات بيعها بانتظار اعتماد المؤسسة، والمنتجات الموجودة لا تُعدَّل ولا تُكرَّر.')
                ->schema([
                    FileUpload::make('file')
                        ->label('ملف Excel أو CSV')
                        ->required()
                        ->storeFiles(false)
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'text/csv',
                            'application/csv',
                            'text/plain',
                            'application/vnd.ms-excel',
                        ])
                        ->maxSize(self::MAX_FILE_KB)
                        ->helperText('الصيغ المقبولة: xlsx أو csv، والحجم الأقصى 10 ميغابايت. يُحفظ الملف مؤقتًا في مساحة خاصة غير منشورة ويُحذف بعد التنفيذ.'),
                ]),
        ])->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('previewImport')
                ->footer([
                    Actions::make([
                        Action::make('preview')
                            ->label('فحص الملف وعرض النتائج')
                            ->icon('heroicon-o-magnifying-glass')
                            ->submit('previewImport'),
                        Action::make('execute')
                            ->label('تنفيذ الاستيراد')
                            ->icon('heroicon-o-check-circle')
                            ->color('success')
                            ->visible(fn (): bool => $this->preview !== null
                                && $this->result === null
                                && ($this->preview['valid'] ?? 0) > 0)
                            ->requiresConfirmation()
                            ->modalHeading('تنفيذ الاستيراد')
                            ->modalDescription(fn (): string => 'سيُستورد الملف «'.($this->previewFileName ?? '').'» كما ظهر في نتيجة الفحص: منتجات جديدة كمسودات بانتظار اعتماد المؤسسة، والموجود يُتخطى دون تعديل. التنفيذ يُسجَّل في سجل التدقيق.')
                            ->modalSubmitActionLabel('تنفيذ الاستيراد')
                            ->action(fn () => $this->executeImport()),
                    ]),
                ]),
            View::make('filament.pages.catalog-import-results'),
        ]);
    }

    /**
     * Step 1: validate the upload, keep a private copy bound by its
     * fingerprint, and run the engine in dry-run mode (zero writes).
     */
    public function previewImport(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        if (count($this->rawUploadedFiles()) > 1) {
            $this->failPreview('اختر ملفًا واحدًا فقط في كل مرة.');

            return;
        }
        $file = $this->uploadedFile($state['file'] ?? null);
        if ($file === null) {
            $this->failPreview('اختر ملف Excel ‏(xlsx) أو CSV أولًا.');

            return;
        }

        $extension = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
        if (! in_array($extension, self::EXTENSIONS, true)) {
            $this->failPreview('صيغة الملف غير مقبولة: ‎.'.$extension.' — المقبول xlsx أو csv فقط.');

            return;
        }
        if ($file->getSize() <= 0 || $file->getSize() > self::MAX_FILE_KB * 1024) {
            $this->failPreview('حجم الملف غير مقبول: الحد الأقصى 10 ميغابايت والملف لا يكون فارغًا.');

            return;
        }

        $token = Str::random(40);
        $relativePath = self::TEMP_DIRECTORY.'/'.$token.'.'.$extension;
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::TEMP_DIRECTORY);
        if (! copy($file->getRealPath(), $disk->path($relativePath))) {
            $this->failPreview('تعذر حفظ نسخة مؤقتة من الملف. حاول مرة أخرى.');

            return;
        }

        try {
            $report = app(CatalogFileImporter::class)->import($disk->path($relativePath), false);
        } catch (\Throwable $e) {
            $disk->delete($relativePath);
            $this->failPreview('تعذر قراءة الملف: '.$e->getMessage());

            return;
        }

        $this->deletePreviewFile();
        $this->preview = $report;
        $this->result = null;
        $this->previewFileName = $file->getClientOriginalName();
        $this->previewToken = $token;
        $this->previewExtension = $extension;
        $this->previewHash = hash_file('sha256', $disk->path($relativePath));

        $create = collect($report['rows'])->where('action', 'create')->count();
        Notification::make()->success()
            ->title('اكتمل فحص الملف دون أي كتابة')
            ->body('سيُنشأ '.$create.' منتجًا كمسودة، وسيُتخطى '.$report['skipped'].' موجودًا، ورُفض '.$report['rejected'].' صفًا. راجع الجدول ثم اضغط «تنفيذ الاستيراد».')
            ->send();
    }

    /**
     * Step 2: apply the exact file that was checked. The private copy
     * must still match the fingerprint from the check, and a different
     * file chosen in the form after the check blocks execution until
     * that file is checked itself.
     */
    public function executeImport(): void
    {
        abort_unless(static::canAccess(), 403);

        if ($this->preview === null || $this->previewToken === null || $this->previewHash === null) {
            Notification::make()->danger()
                ->title('لا يوجد ملف مفحوص')
                ->body('افحص الملف أولًا وراجع نتيجة كل صف، ثم نفّذ الاستيراد.')
                ->send();

            return;
        }

        $currentFiles = $this->rawUploadedFiles();
        $current = count($currentFiles) === 1 ? $currentFiles[0] : null;
        if ($current === null || ! is_file($current->getRealPath())
            || ! hash_equals($this->previewHash, (string) hash_file('sha256', $current->getRealPath()))) {
            Notification::make()->danger()
                ->title('تغيّر الملف بعد الفحص')
                ->body('الملف المختار الآن يختلف عن الملف المفحوص أو أُزيل من الحقل. اختر الملف وافحصه أولًا ثم نفّذ.')
                ->send();

            return;
        }

        $disk = Storage::disk('local');
        $relativePath = $this->previewRelativePath();
        if ($relativePath === null || ! $disk->exists($relativePath)
            || ! hash_equals($this->previewHash, (string) hash_file('sha256', $disk->path($relativePath)))) {
            $this->clearPreview();
            Notification::make()->danger()
                ->title('انتهت صلاحية نسخة الفحص')
                ->body('لم تعد نسخة الملف المفحوص متاحة. ارفع الملف وافحصه من جديد ثم نفّذ.')
                ->send();

            return;
        }

        try {
            $report = app(CatalogFileImporter::class)->import($disk->path($relativePath), true);
        } catch (\Throwable $e) {
            Notification::make()->danger()
                ->title('تعذر تنفيذ الاستيراد')
                ->body($e->getMessage())
                ->send();

            return;
        } finally {
            $disk->delete($relativePath);
        }

        $this->result = $report;
        $this->previewToken = null;
        $this->previewHash = null;
        $this->previewExtension = null;

        Notification::make()->success()
            ->title('اكتمل تنفيذ الاستيراد')
            ->body('أُنشئ '.$report['created'].' منتجًا كمسودة، وتُخطي '.$report['skipped'].' موجودًا، ورُفض '.$report['rejected'].' صفًا. سُجّل التنفيذ في سجل التدقيق.')
            ->send();
    }

    private function failPreview(string $message): void
    {
        $this->clearPreview();
        Notification::make()->danger()->title('تعذر فحص الملف')->body($message)->send();
    }

    private function clearPreview(): void
    {
        $this->deletePreviewFile();
        $this->preview = null;
        $this->result = null;
        $this->previewFileName = null;
        $this->previewToken = null;
        $this->previewHash = null;
        $this->previewExtension = null;
    }

    private function previewRelativePath(): ?string
    {
        if ($this->previewToken === null || $this->previewExtension === null
            || preg_match('/^[A-Za-z0-9]{40}$/', $this->previewToken) !== 1
            || ! in_array($this->previewExtension, self::EXTENSIONS, true)) {
            return null;
        }

        return self::TEMP_DIRECTORY.'/'.$this->previewToken.'.'.$this->previewExtension;
    }

    private function deletePreviewFile(): void
    {
        $relativePath = $this->previewRelativePath();
        if ($relativePath !== null) {
            Storage::disk('local')->delete($relativePath);
        }
    }

    /** Checked copies abandoned without execution do not linger. */
    private function pruneStaleTempFiles(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files(self::TEMP_DIRECTORY) as $file) {
            if ($disk->lastModified($file) < now()->subDay()->timestamp) {
                $disk->delete($file);
            }
        }
    }

    /**
     * Every file currently chosen in the form, from raw state: the
     * validated state alone would silently keep the first file when
     * more than one is present, which must never pass as "the checked
     * file".
     *
     * @return list<TemporaryUploadedFile>
     */
    private function rawUploadedFiles(): array
    {
        $state = $this->data['file'] ?? null;
        $values = is_array($state) ? array_values($state) : [$state];

        return collect($values)
            ->map(fn (mixed $value): ?TemporaryUploadedFile => $this->uploadedFile($value))
            ->filter()
            ->values()
            ->all();
    }

    private function uploadedFile(mixed $state): ?TemporaryUploadedFile
    {
        if (is_array($state)) {
            $state = collect($state)->first();
        }
        if ($state instanceof TemporaryUploadedFile) {
            return $state;
        }
        if (is_string($state) && $state !== '') {
            $file = TemporaryUploadedFile::createFromLivewire($state);

            return $file->exists() ? $file : null;
        }

        return null;
    }
}

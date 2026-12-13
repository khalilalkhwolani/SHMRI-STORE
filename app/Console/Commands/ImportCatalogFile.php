<?php

namespace App\Console\Commands;

use App\Services\CatalogFileImporter;
use Illuminate\Console\Command;

/**
 * Imports the institution catalog Excel/CSV (ADR-020). Dry-run report by
 * default; --apply performs the create-only import. See
 * CatalogFileImporter for the safety contract.
 */
class ImportCatalogFile extends Command
{
    protected $signature = 'shmri:import-catalog-file
        {file : Path to the catalog .xlsx or .csv file}
        {--apply : Actually import (default is a dry-run report with zero writes)}
        {--confirm-production : Explicitly allow running in production}';

    protected $description = 'Import wholesale/retail catalog items from Excel/CSV (dry-run by default, create-only)';

    public function handle(CatalogFileImporter $importer): int
    {
        if (app()->environment('production') && ! $this->option('confirm-production')) {
            $this->error('رفض: مرّر --confirm-production صراحة عند الاستيراد في بيئة الإنتاج.');

            return self::FAILURE;
        }

        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error('الملف غير موجود: '.$file);

            return self::FAILURE;
        }

        try {
            $report = $importer->import($file, (bool) $this->option('apply'));
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($report['rows'] as $row) {
            $units = collect($row['units'])->map(fn (array $unit): string => $unit['name']
                .' ('.($unit['kind'] === 'wholesale' ? 'جملة' : 'تجزئة')
                .($unit['price'] !== null ? ' '.$unit['price'].' ر.س' : ' بلا سعر')
                .($unit['conversion_factor'] !== null ? '، معامل '.$unit['conversion_factor'] : '، بلا معامل')
                .')')->implode(' + ');
            $this->line('صف '.$row['row'].': ['.$row['category'].'] '.$row['name']
                .' — '.$row['sku'].' — '.$row['action']
                .($units !== '' ? ' — '.$units : '')
                .($row['has_image'] ? ' — صورة ✓' : ' — بلا صورة')
                .($row['errors'] !== [] ? ' — أخطاء: '.implode('؛ ', $row['errors']) : ''));
        }
        foreach ($report['warnings'] as $warning) {
            $this->warn('تنبيه: '.$warning);
        }

        if ($report['applied']) {
            $this->info('تم الاستيراد: '.$report['created'].' صنف جديد (مسودات، بانتظار اعتماد المؤسسة)، '
                .$report['skipped'].' موجود سابقًا لم يُمس، '.$report['rejected'].' صف مرفوض.');
        } else {
            $this->info('تقرير فقط — لم يُكتب شيء: '.$report['valid'].' صف صالح، '
                .$report['rejected'].' مرفوض، '.$report['skipped'].' موجود سابقًا. '
                .'للتنفيذ أعد الأمر مع --apply.');
        }

        return self::SUCCESS;
    }
}

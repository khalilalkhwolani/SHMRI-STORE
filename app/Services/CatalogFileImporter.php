<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductSaleUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Bulk catalog import from the institution's Excel/CSV file (ADR-020).
 *
 * No spreadsheet library: xlsx is a zip of XML, parsed directly
 * (shared strings + first worksheet + drawing anchors for the embedded
 * product images). The file columns are: category, image, product name,
 * wholesale unit, retail unit, wholesale price, retail price.
 *
 * Safety contract:
 * - Dry-run by default: a full report (valid/rejected rows with reasons,
 *   would-create / would-skip) and zero writes.
 * - Create-only and idempotent: the generated SKU is a documented hash
 *   of category + normalized name, so re-importing never duplicates and
 *   never touches owner edits, prices, stock, images or publish state.
 * - Existing products are never merged or deleted; possible matches with
 *   the current catalog are reported for institution approval.
 * - New products are drafts with unknown (untracked) stock — no opening
 *   balance is invented. Sale units carry the file's prices and the
 *   conversion factors written in the file, all marked
 *   pending_approval until the institution approves them in the panel.
 */
class CatalogFileImporter
{
    /** File category wording => canonical main category (ADR-019). */
    private const CATEGORY_MAP = [
        'بلاستيك' => ['slug' => 'plastic', 'name' => 'البلاستيك'],
        'البلاستيك' => ['slug' => 'plastic', 'name' => 'البلاستيك'],
        'ورقيات' => ['slug' => 'paper', 'name' => 'الورقيات'],
        'الورقيات' => ['slug' => 'paper', 'name' => 'الورقيات'],
        'منظفات' => ['slug' => 'cleaning-supplies', 'name' => 'المنظفات'],
        'المنظفات' => ['slug' => 'cleaning-supplies', 'name' => 'المنظفات'],
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, valid: int, rejected: int,
     *               created: int, skipped: int, warnings: list<string>, applied: bool}
     */
    public function import(string $path, bool $apply): array
    {
        $rows = $this->parse($path);
        $report = [
            'rows' => [], 'valid' => 0, 'rejected' => 0,
            'created' => 0, 'skipped' => 0, 'warnings' => [], 'applied' => $apply,
        ];

        $prepared = [];
        foreach ($rows as $row) {
            $errors = $this->validateRow($row);
            $sku = $this->skuFor($row['category'], $row['name']);
            $existing = Product::withTrashed()->where('sku', $sku)->first();
            $units = $errors === [] ? $this->deriveUnits($row) : [];
            $entry = [
                'row' => $row['row'], 'name' => $row['name'], 'category' => $row['category'],
                'sku' => $sku, 'errors' => $errors, 'units' => $units,
                'has_image' => $row['image'] !== null,
                'action' => $errors !== [] ? 'rejected' : ($existing !== null ? 'skip-existing' : 'create'),
            ];
            if ($errors !== []) {
                $report['rejected']++;
            } else {
                $report['valid']++;
                if ($existing !== null) {
                    $report['skipped']++;
                }
                // Possible match with a differently-SKU'd current product:
                // reported, never auto-merged.
                $match = Product::query()->merchant()
                    ->where('sku', '!=', $sku)
                    ->whereRaw('TRIM(name) = ?', [trim($row['name'])])
                    ->first();
                if ($match !== null) {
                    $report['warnings'][] = 'صف '.$row['row'].' «'.$row['name']
                        .'» قد يطابق المنتج الحالي '.$match->sku.' — لم يُدمج تلقائيًا.';
                }
                $prepared[] = ['row' => $row, 'sku' => $sku, 'units' => $units, 'existing' => $existing];
            }
            $report['rows'][] = $entry;
        }

        if (! $apply) {
            return $report;
        }

        DB::transaction(function () use ($prepared, &$report): void {
            foreach ($prepared as $item) {
                if ($item['existing'] !== null) {
                    continue;
                }
                $row = $item['row'];
                $category = $this->resolveCategory($row['category']);
                $retail = collect($item['units'])->firstWhere('kind', 'retail')
                    ?? $item['units'][0] ?? null;

                $imagePath = null;
                if ($row['image'] !== null) {
                    $imagePath = 'products/imported/'.strtolower($item['sku']).'.'.$row['image']['extension'];
                    $disk = Storage::disk('public');
                    if (! $disk->exists($imagePath)) {
                        $disk->put($imagePath, $row['image']['contents']);
                    }
                }

                $product = Product::query()->create([
                    'category_id' => $category->id,
                    'name' => trim($row['name']),
                    'slug' => Str::lower($item['sku']),
                    'sku' => $item['sku'],
                    'specifications' => [
                        'وحدة الجملة كما في الملف' => $row['wholesale_unit'],
                        'وحدة التجزئة كما في الملف' => $row['retail_unit'],
                    ],
                    'unit_label' => $retail['name'] ?? 'حبة',
                    'price' => $retail['price'] ?? null,
                    'currency' => 'SAR',
                    'price_type' => ($retail['price'] ?? null) !== null ? 'fixed' : 'inquiry',
                    'stock_quantity' => 0,
                    'reserved_quantity' => 0,
                    'stock_tracked' => false,
                    'image_path' => $imagePath,
                    'status' => 'draft',
                    'is_presentation' => false,
                ]);

                foreach ($item['units'] as $index => $unit) {
                    ProductSaleUnit::query()->create([
                        'product_id' => $product->id,
                        'name' => $unit['name'],
                        'kind' => $unit['kind'],
                        'price' => $unit['price'],
                        'conversion_factor' => $unit['conversion_factor'],
                        'contains_label' => $unit['contains_label'],
                        'is_available' => true,
                        'is_default' => $unit['kind'] === 'retail',
                        'pending_approval' => true,
                        'sort_order' => $index + 1,
                    ]);
                }

                if ($imagePath !== null) {
                    ProductImage::query()->firstOrCreate(
                        ['product_id' => $product->id, 'image_path' => $imagePath],
                        ['alt_text' => trim($row['name']), 'sort_order' => 0],
                    );
                }
                $report['created']++;
            }
        });

        app(AuditLogger::class)->log('catalog.file_imported', null, null, [
            'valid' => $report['valid'], 'rejected' => $report['rejected'],
            'created' => $report['created'], 'skipped' => $report['skipped'],
        ]);

        return $report;
    }

    /** Stable generated SKU: SHMRI-IMP-<first 8 of sha256(category|name)>. */
    public function skuFor(string $category, string $name): string
    {
        $key = $this->normalize($category).'|'.$this->normalize($name);

        return 'SHMRI-IMP-'.strtoupper(substr(hash('sha256', $key), 0, 8));
    }

    private function normalize(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';

        return str_replace(['ة', 'إ', 'أ', 'آ'], ['ه', 'ا', 'ا', 'ا'], $value);
    }

    private function resolveCategory(string $category): Category
    {
        $mapped = self::CATEGORY_MAP[trim($category)] ?? null;
        if ($mapped !== null) {
            return Category::withTrashed()->firstOrCreate(
                ['slug' => $mapped['slug']],
                ['name' => $mapped['name'], 'is_active' => false, 'is_presentation' => false],
            );
        }

        return Category::withTrashed()->firstOrCreate(
            ['slug' => 'cat-'.substr(hash('sha256', $this->normalize($category)), 0, 8)],
            ['name' => trim($category), 'is_active' => false, 'is_presentation' => false],
        );
    }

    /** @param array<string, mixed> $row @return list<string> */
    private function validateRow(array $row): array
    {
        $errors = [];
        if (trim($row['name']) === '') {
            $errors[] = 'اسم المنتج فارغ.';
        }
        if (trim($row['category']) === '') {
            $errors[] = 'التصنيف فارغ.';
        }
        if (trim($row['retail_unit']) === '' && trim($row['wholesale_unit']) === '') {
            $errors[] = 'وحدة البيع فارغة.';
        }
        foreach (['wholesale_price' => 'سعر الجملة', 'retail_price' => 'سعر التجزئة'] as $field => $label) {
            $value = trim((string) $row[$field]);
            if ($value !== '' && (! is_numeric(str_replace(',', '.', $value)) || (float) str_replace(',', '.', $value) < 0)) {
                $errors[] = $label.' غير صالح: '.$value;
            }
        }
        if ($row['image'] !== null
            && ! in_array($row['image']['extension'], ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            $errors[] = 'صيغة الصورة غير مدعومة: '.$row['image']['extension'];
        }

        return $errors;
    }

    /**
     * Sale units from a file row. The parenthetical count in the
     * wholesale unit («كرتون (20 ربطة)») is the conversion factor written
     * by the institution itself; when absent the factor stays null
     * (unapproved, unsellable). Identical wholesale/retail unit + price
     * collapses to a single retail unit.
     *
     * @param  array<string, mixed>  $row
     * @return list<array{name: string, kind: string, price: ?string, conversion_factor: ?int, contains_label: ?string}>
     */
    public function deriveUnits(array $row): array
    {
        $retail = $this->parseUnitLabel($row['retail_unit']);
        $wholesale = $this->parseUnitLabel($row['wholesale_unit']);
        $retailPrice = $this->priceOrNull($row['retail_price']);
        $wholesalePrice = $this->priceOrNull($row['wholesale_price']);

        $sameUnit = $this->normalize($retail['name']) === $this->normalize($wholesale['name']);
        if ($sameUnit && $retailPrice === $wholesalePrice) {
            return [[
                'name' => $retail['name'], 'kind' => 'retail', 'price' => $retailPrice,
                'conversion_factor' => 1, 'contains_label' => $retail['contains'],
            ]];
        }

        $units = [[
            'name' => $retail['name'], 'kind' => 'retail', 'price' => $retailPrice,
            'conversion_factor' => 1, 'contains_label' => $retail['contains'],
        ]];
        if (trim($row['wholesale_unit']) !== '') {
            $units[] = [
                'name' => $wholesale['name'], 'kind' => 'wholesale', 'price' => $wholesalePrice,
                'conversion_factor' => $wholesale['count'],
                'contains_label' => $wholesale['contains'],
            ];
        }

        return $units;
    }

    /** @return array{name: string, contains: ?string, count: ?int} */
    private function parseUnitLabel(string $label): array
    {
        $label = trim(preg_replace('/\s+/u', ' ', $label) ?? '');
        if (preg_match('/^(.*?)\s*\(\s*(\d+)\s*(.*?)\s*\)$/u', $label, $matches) === 1) {
            $inner = trim($matches[3]);

            return [
                'name' => trim($matches[1]),
                'contains' => $matches[2].($inner !== '' ? ' '.$inner : ''),
                'count' => (int) $matches[2],
            ];
        }

        return ['name' => $label, 'contains' => null, 'count' => null];
    }

    private function priceOrNull(mixed $value): ?string
    {
        $value = trim(str_replace(',', '.', (string) $value));
        if ($value === '' || ! is_numeric($value)) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    /**
     * @return list<array{row: int, category: string, name: string, wholesale_unit: string,
     *                    retail_unit: string, wholesale_price: string, retail_price: string,
     *                    image: ?array{contents: string, extension: string, name: string}}>
     */
    public function parse(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'xlsx' => $this->parseXlsx($path),
            'csv' => $this->parseCsv($path),
            default => throw new \InvalidArgumentException('صيغة ملف غير مدعومة: '.$extension.' (xlsx أو csv فقط)'),
        };
    }

    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \InvalidArgumentException('تعذر فتح الملف: '.$path);
        }
        $rows = [];
        $line = 0;
        $columns = null;
        while (($cells = fgetcsv($handle)) !== false) {
            $line++;
            $cells = array_map(fn ($cell): string => trim((string) $cell), $cells);
            if ($columns === null) {
                $columns = $this->mapColumns($cells);

                continue;
            }
            if (implode('', $cells) === '') {
                continue;
            }
            $rows[] = $this->rowFromCells($line, $cells, $columns, null);
        }
        fclose($handle);

        return $rows;
    }

    private function parseXlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \InvalidArgumentException('تعذر فتح ملف Excel: '.$path);
        }

        $shared = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($sharedXml)) {
            $xml = simplexml_load_string($sharedXml);
            foreach ($xml->si ?? [] as $si) {
                $text = '';
                foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                    $text .= (string) $t;
                }
                $shared[] = $text;
            }
        }

        $sheetName = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (is_string($name) && preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name) === 1) {
                $sheetName = $name;
                break;
            }
        }
        if ($sheetName === null) {
            $zip->close();
            throw new \InvalidArgumentException('لا توجد ورقة عمل داخل ملف Excel.');
        }

        $imagesByRow = $this->xlsxImagesByRow($zip);

        $sheet = simplexml_load_string((string) $zip->getFromName($sheetName));
        $rows = [];
        $columns = null;
        foreach ($sheet->sheetData->row ?? [] as $rowElement) {
            $rowNumber = (int) $rowElement['r'];
            $cells = [];
            foreach ($rowElement->c ?? [] as $cell) {
                $reference = (string) $cell['r'];
                $column = preg_replace('/\d+$/', '', $reference) ?? '';
                $index = $this->columnIndex($column);
                $type = (string) $cell['t'];
                $value = isset($cell->v) ? (string) $cell->v : '';
                if ($type === 's') {
                    $value = $shared[(int) $value] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = '';
                    foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                        $value .= (string) $t;
                    }
                }
                $cells[$index] = trim($value);
            }
            if ($cells === [] || implode('', $cells) === '') {
                continue;
            }
            // Keep column positions: empty cells (the image column) are
            // absent from the XML and must not shift later columns.
            $filled = [];
            for ($index = 0; $index <= max(array_keys($cells)); $index++) {
                $filled[] = $cells[$index] ?? '';
            }
            $cells = $filled;
            if ($columns === null) {
                $columns = $this->mapColumns($cells);

                continue;
            }
            $rows[] = $this->rowFromCells($rowNumber, $cells, $columns, $imagesByRow[$rowNumber] ?? null);
        }
        $zip->close();

        return $rows;
    }

    /**
     * Embedded images keyed by 1-based sheet row, via drawing anchors.
     *
     * @return array<int, array{contents: string, extension: string, name: string}>
     */
    private function xlsxImagesByRow(ZipArchive $zip): array
    {
        $drawing = $zip->getFromName('xl/drawings/drawing1.xml');
        $rels = $zip->getFromName('xl/drawings/_rels/drawing1.xml.rels');
        if (! is_string($drawing) || ! is_string($rels)) {
            return [];
        }
        $targets = [];
        $relsXml = simplexml_load_string($rels);
        foreach ($relsXml->Relationship ?? [] as $relationship) {
            $targets[(string) $relationship['Id']] = (string) $relationship['Target'];
        }

        $images = [];
        $drawingXml = simplexml_load_string($drawing);
        $anchors = $drawingXml->xpath('//*[local-name()="twoCellAnchor" or local-name()="oneCellAnchor"]') ?: [];
        foreach ($anchors as $anchor) {
            $from = $anchor->xpath('./*[local-name()="from"]/*[local-name()="row"]') ?: [];
            $blips = $anchor->xpath('.//*[local-name()="blip"]') ?: [];
            if ($from === [] || $blips === []) {
                continue;
            }
            $row = (int) $from[0] + 1;
            $embed = (string) $blips[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['embed'];
            $target = $targets[$embed] ?? null;
            if ($target === null) {
                continue;
            }
            $mediaPath = 'xl/'.ltrim(str_replace('../', '', $target), '/');
            $contents = $zip->getFromName($mediaPath);
            if (! is_string($contents)) {
                continue;
            }
            $images[$row] = [
                'contents' => $contents,
                'extension' => strtolower(pathinfo($mediaPath, PATHINFO_EXTENSION)),
                'name' => basename($mediaPath),
            ];
        }

        return $images;
    }

    /**
     * Map header cells to fields by Arabic header wording; falls back to
     * the institution file's fixed column order.
     *
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    private function mapColumns(array $headers): array
    {
        $map = [];
        foreach ($headers as $index => $header) {
            $header = trim($header);
            $field = match (true) {
                str_contains($header, 'التصنيف') => 'category',
                str_contains($header, 'اسم المنتج') || $header === 'المنتج' => 'name',
                str_contains($header, 'وحدة') && str_contains($header, 'جملة') => 'wholesale_unit',
                str_contains($header, 'وحدة') && str_contains($header, 'تجزئة') => 'retail_unit',
                str_contains($header, 'سعر') && str_contains($header, 'جملة') => 'wholesale_price',
                str_contains($header, 'سعر') && str_contains($header, 'تجزئة') => 'retail_price',
                default => null,
            };
            if ($field !== null && ! isset($map[$field])) {
                $map[$field] = $index;
            }
        }
        // Fixed order fallback: category, image, name, wholesale unit,
        // retail unit, wholesale price, retail price.
        $fallback = [
            'category' => 0, 'name' => 2, 'wholesale_unit' => 3,
            'retail_unit' => 4, 'wholesale_price' => 5, 'retail_price' => 6,
        ];
        foreach ($fallback as $field => $index) {
            $map[$field] ??= $index;
        }

        return $map;
    }

    /**
     * @param  list<string>  $cells
     * @param  array<string, int>  $columns
     * @param  ?array{contents: string, extension: string, name: string}  $image
     * @return array<string, mixed>
     */
    private function rowFromCells(int $rowNumber, array $cells, array $columns, ?array $image): array
    {
        $get = fn (string $field): string => trim((string) ($cells[$columns[$field]] ?? ''));

        return [
            'row' => $rowNumber,
            'category' => $get('category'),
            'name' => $get('name'),
            'wholesale_unit' => $get('wholesale_unit'),
            'retail_unit' => $get('retail_unit'),
            'wholesale_price' => $get('wholesale_price'),
            'retail_price' => $get('retail_price'),
            'image' => $image,
        ];
    }

    private function columnIndex(string $column): int
    {
        $index = 0;
        foreach (str_split(strtoupper($column)) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }
}

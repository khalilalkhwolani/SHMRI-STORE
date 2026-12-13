<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSaleUnit;
use App\Services\CatalogFileImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function ciCsv(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'ci-').'.csv';
    $handle = fopen($path, 'wb');
    fputcsv($handle, ['التصنيف', 'الصورة', 'اسم المنتج', 'وحدة البيع جملة', 'وحدة البيع للتجزئة', 'سعر الوحدة جملة', 'سعر الوحدة تجزئة']);
    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }
    fclose($handle);

    return $path;
}

it('dry-run reports without writing, apply creates drafts with pending units', function (): void {
    $file = ciCsv([
        ['ورقيات', '', 'اكواب ورقية 9 انز', 'كرتون (20 ربطة)', 'ربطه (50 حبة )', '110', '6.25'],
        ['منظفات', '', 'فيري ليمون 30 لتر', 'حبة', 'حبة', '50', '50'],
        ['بلاستيك', '', 'صنف بلا معامل', 'كرتون', 'ربطة', '80', '5'],
        ['', '', '', 'كرتون', 'ربطة', 'x', '5'],
    ]);
    $importer = app(CatalogFileImporter::class);

    $dry = $importer->import($file, false);
    expect($dry['valid'])->toBe(3)->and($dry['rejected'])->toBe(1)
        ->and(Product::count())->toBe(0);

    $applied = $importer->import($file, true);
    expect($applied['created'])->toBe(3)
        ->and(Product::count())->toBe(3)
        ->and(Product::where('status', 'draft')->count())->toBe(3)
        ->and(Product::where('stock_tracked', false)->count())->toBe(3)
        ->and(ProductSaleUnit::where('pending_approval', true)->count())->toBe(5);

    $cups = Product::where('name', 'اكواب ورقية 9 انز')->firstOrFail();
    expect($cups->category->slug)->toBe('paper')
        ->and($cups->saleUnits)->toHaveCount(2)
        ->and($cups->saleUnits->firstWhere('kind', 'wholesale')->conversion_factor)->toBe(20)
        ->and($cups->saleUnits->firstWhere('kind', 'wholesale')->price)->toBe('110.00')
        ->and($cups->saleUnits->firstWhere('kind', 'retail')->contains_label)->toBe('50 حبة')
        ->and($cups->isPurchasable())->toBeFalse(); // draft + pending + untracked

    $single = Product::where('name', 'فيري ليمون 30 لتر')->firstOrFail();
    expect($single->saleUnits)->toHaveCount(1)
        ->and($single->category->slug)->toBe('cleaning-supplies');

    $noFactor = Product::where('name', 'صنف بلا معامل')->firstOrFail();
    expect($noFactor->saleUnits->firstWhere('kind', 'wholesale')->conversion_factor)->toBeNull()
        ->and($noFactor->saleUnits->firstWhere('kind', 'wholesale')->isSellable())->toBeFalse();

    @unlink($file);
});

it('re-import is idempotent and never touches existing products or owner edits', function (): void {
    $existing = Product::factory()->create([
        'sku' => 'SHMRI-PC-07', 'name' => 'أكواب ورقية 7 أونصات',
        'price' => '99.00', 'stock_quantity' => 7,
    ]);
    $file = ciCsv([
        ['ورقيات', '', 'كاسات ورقية للشاي 7 انز', 'كرتون (20 ربطه)', 'ربطه (50 حبة )', '60', '5'],
    ]);
    $importer = app(CatalogFileImporter::class);
    $importer->import($file, true);

    // Owner edits the imported draft, then re-imports the same file.
    $imported = Product::where('sku', 'like', 'SHMRI-IMP-%')->firstOrFail();
    $imported->update(['name' => 'اسم معتمد من المؤسسة', 'price' => '7.00']);
    $second = $importer->import($file, true);

    expect($second['created'])->toBe(0)->and($second['skipped'])->toBe(1)
        ->and(Product::count())->toBe(2)
        ->and($imported->fresh()->name)->toBe('اسم معتمد من المؤسسة')
        ->and($imported->fresh()->price)->toBe('7.00')
        ->and($existing->fresh()->price)->toBe('99.00')
        ->and($existing->fresh()->stock_quantity)->toBe(7);

    @unlink($file);
});

it('parses xlsx with embedded images anchored to rows', function (): void {
    Storage::fake('public');
    // Minimal xlsx: shared strings + one sheet + drawing with one image.
    $path = tempnam(sys_get_temp_dir(), 'ci-').'.xlsx';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $strings = ['التصنيف', 'الصورة', 'اسم المنتج', 'وحدة البيع جملة', 'وحدة البيع للتجزئة',
        'سعر الوحدة جملة', 'سعر الوحدة تجزئة', 'بلاستيك', 'علب صوص', 'كرتون (20 ربطه)', 'ربطه (100 حبة )'];
    $si = collect($strings)->map(fn ($s) => '<si><t>'.$s.'</t></si>')->implode('');
    $zip->addFromString('xl/sharedStrings.xml',
        '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.$si.'</sst>');
    $header = collect(range(0, 6))->map(fn ($i) => '<c r="'.chr(65 + $i).'1" t="s"><v>'.$i.'</v></c>')->implode('');
    $zip->addFromString('xl/worksheets/sheet1.xml',
        '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
        .'<row r="1">'.$header.'</row>'
        .'<row r="2"><c r="A2" t="s"><v>7</v></c><c r="C2" t="s"><v>8</v></c>'
        .'<c r="D2" t="s"><v>9</v></c><c r="E2" t="s"><v>10</v></c>'
        .'<c r="F2"><v>110</v></c><c r="G2"><v>8</v></c></row>'
        .'</sheetData></worksheet>');
    $zip->addFromString('xl/drawings/drawing1.xml',
        '<?xml version="1.0"?><xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" '
        .'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
        .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        .'<xdr:twoCellAnchor><xdr:from><xdr:col>1</xdr:col><xdr:row>1</xdr:row></xdr:from>'
        .'<xdr:to><xdr:col>1</xdr:col><xdr:row>1</xdr:row></xdr:to>'
        .'<xdr:pic><xdr:blipFill><a:blip r:embed="rId1"/></xdr:blipFill></xdr:pic></xdr:twoCellAnchor></xdr:wsDr>');
    $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels',
        '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/image1.jpeg"/></Relationships>');
    $zip->addFromString('xl/media/image1.jpeg', "\xFF\xD8\xFF\xE0fake-jpeg");
    $zip->close();

    $report = app(CatalogFileImporter::class)->import($path, true);
    expect($report['created'])->toBe(1)
        ->and($report['rows'][0]['has_image'])->toBeTrue();

    $product = Product::firstOrFail();
    expect($product->name)->toBe('علب صوص')
        ->and($product->image_path)->not->toBeNull()
        ->and($product->saleUnits->firstWhere('kind', 'wholesale')->conversion_factor)->toBe(20);
    Storage::disk('public')->assertExists($product->image_path);

    @unlink($path);
});

it('bundle export/import round-trips sale units', function (): void {
    $category = Category::factory()->create(['slug' => 'plastic', 'name' => 'البلاستيك']);
    $product = Product::factory()->create([
        'category_id' => $category->id, 'sku' => 'UNIT-01', 'price_type' => 'fixed',
        'price' => '6.25', 'unit_label' => 'ربطة',
    ]);
    ProductSaleUnit::query()->create([
        'product_id' => $product->id, 'name' => 'ربطة', 'kind' => 'retail',
        'price' => '6.25', 'conversion_factor' => 1, 'is_default' => true,
    ]);
    ProductSaleUnit::query()->create([
        'product_id' => $product->id, 'name' => 'كرتون', 'kind' => 'wholesale',
        'price' => '110.00', 'conversion_factor' => 20, 'contains_label' => '20 ربطة',
        'pending_approval' => true,
    ]);

    $bundle = tempnam(sys_get_temp_dir(), 'ci-bundle-').'.zip';
    $this->artisan('shmri:export-catalog', ['output' => $bundle])->assertSuccessful();

    // Simulate the owner machine: product + units gone, bundle imported.
    $product->forceDelete();
    $this->artisan('shmri:import-catalog', ['bundle' => $bundle])->assertSuccessful();

    $restored = Product::where('sku', 'UNIT-01')->firstOrFail();
    expect($restored->saleUnits)->toHaveCount(2)
        ->and($restored->saleUnits->firstWhere('kind', 'wholesale')->conversion_factor)->toBe(20)
        ->and($restored->saleUnits->firstWhere('kind', 'wholesale')->pending_approval)->toBeTrue()
        ->and($restored->saleUnits->firstWhere('kind', 'retail')->is_default)->toBeTrue();

    @unlink($bundle);
});

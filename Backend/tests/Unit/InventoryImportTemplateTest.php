<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\ImportExportController;
use App\Http\Controllers\Admin\InventoryController;
use App\Imports\InventoryImport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InventoryImportTemplateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('inventory_categories');
        Schema::create('inventory_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        DB::table('inventory_categories')->insert([
            'name' => 'Tools',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('inventory_categories');

        parent::tearDown();
    }

    public function test_excel_template_has_choice_lists_and_no_unit_cost_column(): void
    {
        $request = Request::create(
            '/admin/inventories/import-template?format=xlsx',
            'GET'
        );
        $response = app(InventoryController::class)->importTemplate($request);

        $this->assertSame(
            'attachment; filename=inventory-import-template.xlsx',
            $response->headers->get('Content-Disposition')
        );

        ob_start();
        $response->sendContent();
        $contents = ob_get_clean();
        $temporaryFile = tempnam(sys_get_temp_dir(), 'inventory-template-');

        try {
            file_put_contents($temporaryFile, $contents);
            $spreadsheet = IOFactory::load($temporaryFile);
            $sheet = $spreadsheet->getSheetByName('Inventory');
            $headers = $sheet->rangeToArray('A1:L1')[0];

            $this->assertNotContains('unit_cost', $headers);
            $this->assertSame('=InventoryCategories', $sheet->getCell('E2')->getDataValidation()->getFormula1());
            $this->assertSame('whole', $sheet->getCell('F2')->getDataValidation()->getType());
            $this->assertSame('=InventoryStatuses', $sheet->getCell('H2')->getDataValidation()->getFormula1());
            $this->assertSame('=InventoryConditions', $sheet->getCell('I2')->getDataValidation()->getFormula1());
            $this->assertSame('Tools', $spreadsheet->getSheetByName('Options')->getCell('A1')->getValue());
        } finally {
            @unlink($temporaryFile);
        }
    }

    public function test_csv_template_format_is_not_supported(): void
    {
        $request = Request::create('/admin/inventories/import-template?format=csv', 'GET');

        $this->expectException(HttpException::class);
        app(InventoryController::class)->importTemplate($request);
    }

    public function test_csv_inventory_upload_is_rejected(): void
    {
        $request = Request::create(
            '/admin/inventories/import',
            'POST',
            ['duplicate_strategy' => 'skip'],
            [],
            ['file' => UploadedFile::fake()->create('inventory.csv', 1, 'text/csv')]
        );

        $this->expectException(ValidationException::class);
        app(InventoryController::class)->import($request);
    }

    public function test_import_accepts_tool_name_and_qty_headers_without_unit_cost(): void
    {
        $import = new InventoryImport(1);
        $normalize = new \ReflectionMethod($import, 'normalizeRow');
        $data = $normalize->invoke($import, [
            'item_code' => 'RGV-100',
            'tool_name' => 'Impact Wrench',
            'brand' => 'INGCO',
            'category' => 'Tools',
            'qty' => 3,
            'unit' => 'unit/s',
        ]);

        $this->assertSame('Impact Wrench', $data['name']);
        $this->assertSame('INGCO', $data['brand']);
        $this->assertSame(3, $data['quantity']);
        $this->assertNull($data['unit_cost']);
    }

    public function test_import_preview_accepts_the_template_fields_without_unit_cost(): void
    {
        $controller = app(ImportExportController::class);
        $normalize = new \ReflectionMethod($controller, 'normalizePreviewRow');
        $validate = new \ReflectionMethod($controller, 'validatePreviewRow');
        $data = $normalize->invoke($controller, [
            'Item Code' => 'RGV-100',
            'Tool name' => 'Impact Wrench',
            'Brand' => 'INGCO',
            'Category' => 'Tools',
            'Qty.' => '3',
            'Unit' => 'unit/s',
            'Status' => 'available',
            'Condition' => 'good',
        ]);

        $this->assertSame([], $validate->invoke($controller, $data, 'inventory'));
        $this->assertSame('Impact Wrench', $data['name']);
        $this->assertSame('3', $data['quantity']);
    }

    public function test_import_preview_rejects_categories_outside_the_active_catalogue(): void
    {
        $controller = app(ImportExportController::class);
        $normalize = new \ReflectionMethod($controller, 'normalizePreviewRow');
        $validate = new \ReflectionMethod($controller, 'validatePreviewRow');
        $data = $normalize->invoke($controller, [
            'Item Code' => 'RGV-100',
            'Tool name' => 'Unlisted Item',
            'Category' => 'Custom Category',
            'Qty.' => '3',
        ]);

        $this->assertSame(
            ['Category must match an active inventory category'],
            $validate->invoke($controller, $data, 'inventory'),
        );
    }
}

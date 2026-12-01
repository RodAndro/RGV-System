<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessInventoryImport;
use App\Models\ImportLog;
use App\Models\Inventory;
use App\Models\InventoryCategory;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $query = Inventory::with(['category']);

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('letter')) {
            $letter = $request->letter;
            $query->where('name', 'like', $letter.'%');
        }

        if ($request->filled('q')) {
            $search = '%'.$request->q.'%';
            $query->where(function ($query) use ($search) {
                $query->where('item_code', 'like', $search)
                    ->orWhere('name', 'like', $search)
                    ->orWhere('description', 'like', $search);
            });
        }

        $perPage = in_array((int) $request->get('per_page'), [10, 25, 50, 100]) ? (int) $request->get('per_page') : 10;
        $inventories = $query->latest()->paginate($perPage)->appends($request->except('page'));
        $categories = InventoryCategory::active()->get();

        $stats = Cache::remember('admin.stats.inventory', now()->addSeconds(20), function () {
            $row = Inventory::query()->selectRaw("COUNT(*) as total, COUNT(CASE WHEN status = 'available' THEN 1 END) as available, COUNT(CASE WHEN status = 'borrowed' THEN 1 END) as borrowed, COUNT(CASE WHEN status = 'maintenance' THEN 1 END) as maintenance, COUNT(CASE WHEN status = 'damaged' THEN 1 END) as damaged")
                ->first();

            return array_map('intval', $row->getAttributes());
        });

        return view('admin.inventories.index', compact('inventories', 'categories', 'stats'));
    }

    public function create()
    {
        $categories = InventoryCategory::active()->get();
        $categoryUnits = $this->getCategoryUnits();

        return view('admin.inventories.create', compact('categories', 'categoryUnits'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'item_code' => ['required', 'string', 'max:255', Rule::unique('inventories', 'item_code')->withoutTrashed()],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'required|exists:inventory_categories,id',
            'quantity' => 'required|integer|min:0',
            'unit' => 'required|string',
            'unit_cost' => 'nullable|numeric|min:0',
            'status' => 'required|in:available,borrowed,maintenance,damaged',
            'condition' => 'required|in:new,good,fair,poor',
            'location' => 'nullable|string',
            'low_stock_threshold' => 'required|integer|min:0',
            'date_added' => 'required|date',
        ]);

        $duplicateItem = Inventory::query()
            ->where('category_id', $request->category_id)
            ->whereRaw('LOWER(name) = ?', [strtolower($request->name)])
            ->exists();

        if ($duplicateItem) {
            return back()
                ->with('error', 'Duplicate inventory item detected. This item name already exists in the selected category.')
                ->withInput();
        }

        $inventory = Inventory::create($data);

        return redirect()->route('admin.inventories.index')
            ->with('success', 'Inventory item added successfully.');
    }

    public function show(Inventory $inventory)
    {
        $inventory->load(['category', 'borrowItems']);

        return view('admin.inventories.show', compact('inventory'));
    }

    public function edit(Inventory $inventory)
    {
        $categories = InventoryCategory::active()->get();
        $categoryUnits = $this->getCategoryUnits();

        return view('admin.inventories.edit', compact('inventory', 'categories', 'categoryUnits'));
    }

    public function update(Request $request, Inventory $inventory)
    {
        $data = $request->validate([
            'item_code' => ['required', 'string', 'max:255', Rule::unique('inventories', 'item_code')->ignore($inventory->id)->withoutTrashed()],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'required|exists:inventory_categories,id',
            'quantity' => 'required|integer|min:0',
            'unit' => 'required|string',
            'unit_cost' => 'nullable|numeric|min:0',
            'status' => 'required|in:available,borrowed,maintenance,damaged',
            'condition' => 'required|in:new,good,fair,poor',
            'location' => 'nullable|string',
            'low_stock_threshold' => 'required|integer|min:0',
            'date_added' => 'required|date',
        ]);

        $duplicateItem = Inventory::query()
            ->where('category_id', $request->category_id)
            ->whereRaw('LOWER(name) = ?', [strtolower($request->name)])
            ->whereKeyNot($inventory->id)
            ->exists();

        if ($duplicateItem) {
            return back()
                ->with('error', 'Duplicate inventory item detected. This item name already exists in the selected category.')
                ->withInput();
        }

        $inventory->update($data);

        return redirect()->route('admin.inventories.index')
            ->with('success', 'Inventory item updated successfully.');
    }

    public function destroy(Inventory $inventory)
    {
        Inventory::destroy($inventory->id);

        return redirect()->route('admin.inventories.index')
            ->with('success', 'Inventory item deleted successfully.');
    }

    public function lowStock()
    {
        $inventories = Inventory::lowStock()->with(['category'])->get();

        return view('admin.inventories.low-stock', compact('inventories'));
    }

    public function generateQrCode(string $token)
    {
        abort_unless(preg_match('/\\AQR-[A-Z0-9]{32}\\z/', $token) === 1, 404);

        $inventory = Inventory::with('category:id,name')->where('qr_token', $token)->firstOrFail();
        abort_unless(function_exists('imagecreatetruecolor'), 500, 'The GD extension is required to generate QR downloads.');

        $matrix = Encoder::encode($inventory->qrUrl(), ErrorCorrectionLevel::H())->getMatrix();
        $size = 600;
        $labelHeight = 92;
        $quietZone = 4;
        $totalModules = $matrix->getWidth() + ($quietZone * 2);
        $moduleSize = intdiv($size, $totalModules);
        $offset = intdiv($size - ($totalModules * $moduleSize), 2) + ($quietZone * $moduleSize);
        $image = imagecreatetruecolor($size, $size + $labelHeight);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, $white);

        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                if ($matrix->get($x, $y) === 1) {
                    imagefilledrectangle(
                        $image,
                        $offset + ($x * $moduleSize),
                        $offset + ($y * $moduleSize),
                        $offset + (($x + 1) * $moduleSize) - 1,
                        $offset + (($y + 1) * $moduleSize) - 1,
                        $black,
                    );
                }
            }
        }

        $this->drawQrLabel(
            $image,
            '#'.$inventory->item_code,
            $size,
            $size,
            $labelHeight,
            $black,
        );

        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = ob_get_clean();
        imagedestroy($image);

        $filename = Str::slug(implode('-', array_filter([
            $inventory->item_code,
            $inventory->name,
            $inventory->category?->name,
        ]))).'.jpg';

        return response($jpeg)->withHeaders([
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Draws the item code centred in the band below the QR code.
     *
     * @param  \GdImage  $image
     */
    private function drawQrLabel($image, string $label, int $width, int $top, int $height, int $color): void
    {
        $font = resource_path('fonts/DejaVuSans-Bold.ttf');
        $maxWidth = $width - 48;

        if (function_exists('imagettftext') && is_readable($font)) {
            $fontSize = 38;
            $box = imagettfbbox($fontSize, 0, $font, $label);

            while (is_array($box) && $fontSize > 16 && ($box[2] - $box[0]) > $maxWidth) {
                $fontSize -= 2;
                $box = imagettfbbox($fontSize, 0, $font, $label);
            }

            if (is_array($box)) {
                $textWidth = $box[2] - $box[0];
                $textHeight = $box[1] - $box[7];
                $x = (int) round(($width - $textWidth) / 2) - $box[0];
                $y = $top + (int) round(($height - $textHeight) / 2) - $box[7];

                imagettftext($image, $fontSize, 0, $x, $y, $color, $font, $label);

                return;
            }
        }

        // Fallback when FreeType is unavailable: scale GD's bitmap font so the
        // label is still legible on the 600px image.
        $builtIn = 5;
        $textWidth = imagefontwidth($builtIn) * strlen($label);
        $textHeight = imagefontheight($builtIn);
        $layer = imagecreatetruecolor($textWidth, $textHeight);
        $layerWhite = imagecolorallocate($layer, 255, 255, 255);
        imagefill($layer, 0, 0, $layerWhite);
        imagestring($layer, $builtIn, 0, 0, $label, $color);

        $scale = max(1, min(4, intdiv($maxWidth, $textWidth)));
        $targetWidth = $textWidth * $scale;
        $targetHeight = $textHeight * $scale;
        imagecopyresized(
            $image,
            $layer,
            intdiv($width - $targetWidth, 2),
            $top + intdiv($height - $targetHeight, 2),
            0,
            0,
            $targetWidth,
            $targetHeight,
            $textWidth,
            $textHeight,
        );
        imagedestroy($layer);
    }

    /**
     * Download the Excel inventory import template.
     */
    public function importTemplate(Request $request)
    {
        abort_unless($request->query('format', 'xlsx') === 'xlsx', 422);

        return $this->downloadInventoryXlsxTemplate();
    }

    private function downloadInventoryXlsxTemplate()
    {
        $columns = [
            'item_code',
            'name',
            'brand',
            'description',
            'category',
            'quantity',
            'unit',
            'status',
            'condition',
            'location',
            'low_stock_threshold',
            'date_added',
        ];
        $categories = InventoryCategory::active()
            ->orderBy('name')
            ->pluck('name')
            ->all();
        $categories = $categories ?: ['General'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Inventory');
        $sheet->fromArray($columns, null, 'A1');
        $sheet->getStyle('A1:L1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:L1');

        foreach ([
            'A' => 18, 'B' => 28, 'C' => 18, 'D' => 36, 'E' => 24, 'F' => 14,
            'G' => 14, 'H' => 18, 'I' => 18, 'J' => 22, 'K' => 22, 'L' => 16,
        ] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $options = $spreadsheet->createSheet();
        $options->setTitle('Options');
        $options->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $statusOptions = ['available', 'borrowed', 'maintenance', 'damaged'];
        $conditionOptions = ['new', 'good', 'fair', 'poor'];

        foreach ($categories as $index => $category) {
            $options->setCellValue('A' . ($index + 1), $category);
        }
        foreach ($statusOptions as $index => $status) {
            $options->setCellValue('B' . ($index + 1), $status);
        }
        foreach ($conditionOptions as $index => $condition) {
            $options->setCellValue('C' . ($index + 1), $condition);
        }

        $spreadsheet->addNamedRange(new NamedRange(
            'InventoryCategories',
            $options,
            '$A$1:$A$' . count($categories)
        ));
        $spreadsheet->addNamedRange(new NamedRange(
            'InventoryStatuses',
            $options,
            '$B$1:$B$' . count($statusOptions)
        ));
        $spreadsheet->addNamedRange(new NamedRange(
            'InventoryConditions',
            $options,
            '$C$1:$C$' . count($conditionOptions)
        ));

        $this->applyListValidation($sheet, 'E', '=InventoryCategories', false);
        $this->applyListValidation($sheet, 'H', '=InventoryStatuses');
        $this->applyListValidation($sheet, 'I', '=InventoryConditions');
        $this->applyQuantityValidation($sheet, 'F');
        $spreadsheet->setActiveSheetIndex(0);

        return response()->streamDownload(
            static fn () => (new Xlsx($spreadsheet))->save('php://output'),
            'inventory-import-template.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    private function applyListValidation(
        Worksheet $sheet,
        string $column,
        string $formula,
        bool $showErrorMessage = true
    ): void {
        $validation = (new DataValidation())
            ->setType(DataValidation::TYPE_LIST)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setAllowBlank(false)
            ->setShowInputMessage(true)
            ->setShowErrorMessage($showErrorMessage)
            ->setErrorTitle('Invalid value')
            ->setError('Choose a value from the list.')
            ->setPromptTitle('Choose a value')
            ->setPrompt('Select a value from the dropdown list.')
            ->setFormula1($formula);

        for ($row = 2; $row <= 1001; $row++) {
            $sheet->getCell("{$column}{$row}")
                ->setDataValidation(clone $validation);
        }
    }

    private function applyQuantityValidation(Worksheet $sheet, string $column): void
    {
        $validation = (new DataValidation())
            ->setType(DataValidation::TYPE_WHOLE)
            ->setOperator(DataValidation::OPERATOR_GREATERTHANOREQUAL)
            ->setFormula1('0')
            ->setAllowBlank(false)
            ->setShowErrorMessage(true)
            ->setErrorTitle('Invalid quantity')
            ->setError('Enter a whole number greater than or equal to zero.');

        for ($row = 2; $row <= 1001; $row++) {
            $sheet->getCell("{$column}{$row}")
                ->setDataValidation(clone $validation);
        }
    }

    /**
     * Import inventory items from an uploaded Excel file.
     */
    public function import(Request $request)
    {
        $validated = $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:51200',
            'duplicate_strategy' => 'required|in:skip,update',
        ]);

        $file = $validated['file'];
        $path = $file->store('imports', 'local');
        $duplicateStrategy = $validated['duplicate_strategy'];

        $importLog = ImportLog::create([
            'user_id' => auth()->id(),
            'type' => 'inventory',
            'file_name' => $file->getClientOriginalName(),
            'status' => 'queued',
            'duplicate_strategy' => $duplicateStrategy,
        ]);

        ProcessInventoryImport::dispatch(
            $importLog->id,
            Storage::disk('local')->path($path),
            $duplicateStrategy
        );

        return back()->with('success', 'Inventory import queued. It will process in the background.');
    }

    /**
     * Get unit options mapped by category
     * This defines the appropriate units for each category type
     */
    private function getCategoryUnits(): array
    {
        $categories = InventoryCategory::active()->get();

        $unitMapping = [
            'Electronics' => ['pcs', 'sets', 'boxes'],
            'Software' => ['licenses', 'pcs', 'subscriptions'],
            'Hardware' => ['pcs', 'boxes', 'kg'],
            'Office Supplies' => ['pcs', 'boxes', 'reams', 'packets'],
            'Tools' => ['pcs', 'sets', 'boxes'],
            'Materials' => ['kg', 'lbs', 'meters', 'boxes'],
            'Chemicals' => ['liters', 'kg', 'bottles', 'containers'],
        ];

        $result = [];
        foreach ($categories as $category) {
            // Check if category has a specific unit mapping
            $categoryName = $category->name;

            if (isset($unitMapping[$categoryName])) {
                $result[$category->id] = $unitMapping[$categoryName];
            } else {
                // Default units for unknown categories
                $result[$category->id] = ['pcs', 'kg', 'lbs', 'meters', 'liters', 'boxes', 'sets'];
            }
        }

        return $result;
    }
}

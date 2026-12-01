<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\ImportExportController;
use App\Models\ExportLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportExportFilenameTest extends TestCase
{
    public function test_report_downloads_use_descriptive_filenames(): void
    {
        Storage::fake('local');

        foreach ([
            ['bookings', 'pdf', 'bookings-report'],
            ['inventory', 'xlsx', 'inventory-report'],
        ] as [$type, $format, $prefix]) {
            $path = "exports/{$type}-stored.{$format}";
            Storage::disk('local')->put($path, 'test export');

            $exportLog = new ExportLog;
            $exportLog->forceFill([
                'type' => $type,
                'format' => $format,
                'file_path' => $path,
                'created_at' => Carbon::parse('2026-12-01 12:00:00'),
            ]);

            $response = app(ImportExportController::class)->downloadExport($exportLog);

            $this->assertStringContainsString(
                "{$prefix}-2026-12-01.{$format}",
                $response->headers->get('Content-Disposition')
            );
        }
    }
}

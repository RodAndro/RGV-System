<?php

namespace Tests\Feature;

use App\Jobs\GenerateExport;
use App\Models\ExportLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class PdfExportSignaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_and_inventory_export_jobs_enable_signature_blocks(): void
    {
        Storage::fake('local');
        $loadedViews = [];
        $pdf = Mockery::mock(DomPdfDocument::class);
        $pdf->shouldReceive('output')->twice()->andReturn('%PDF-1.4 test');
        $pdf->shouldReceive('setPaper')->once()->with('a4', 'landscape')->andReturnSelf();

        Pdf::shouldReceive('loadView')
            ->twice()
            ->andReturnUsing(function (string $view, array $data) use (&$loadedViews, $pdf) {
                $loadedViews[$view] = $data;

                return $pdf;
            });

        foreach ([
            ['bookings', 'pdf.bookings', 'bookings'],
            ['inventory', 'pdf.inventory', 'inventories'],
        ] as [$type, $view, $variable]) {
            $exportLog = ExportLog::create([
                'type' => $type,
                'format' => 'pdf',
                'status' => 'queued',
                'filters' => [],
                'columns' => [],
                'record_count' => 0,
            ]);

            (new GenerateExport($exportLog->id))->handle();

            $this->assertSame(true, $loadedViews[$view]['includeSignatures']);
            $this->assertArrayHasKey($variable, $loadedViews[$view]);
            Storage::disk('local')->assertExists($exportLog->fresh()->file_path);
        }
    }

    public function test_signature_blocks_are_separate_and_blank_in_both_pdf_templates(): void
    {
        foreach ([
            ['pdf.bookings', 'bookings'],
            ['pdf.inventory', 'inventories'],
        ] as [$view, $variable]) {
            $html = view($view, [$variable => collect(), 'includeSignatures' => true])->render();

            $this->assertStringContainsString('Signed by', $html);
            $this->assertStringContainsString('Witnessed by', $html);
            $this->assertStringContainsString('Signature over Printed Name', $html);
            $this->assertSame(2, substr_count($html, 'class="signature-line"'));

            $pdf = Pdf::loadView($view, [$variable => collect(), 'includeSignatures' => true]);
            if ($variable === 'bookings') {
                $pdf->setPaper('a4', 'landscape');
            }
            $this->assertStringStartsWith('%PDF-', $pdf->output());

            $withoutSignatures = view($view, [$variable => collect()])->render();
            $this->assertStringNotContainsString('Signed by', $withoutSignatures);
            $this->assertStringNotContainsString('Witnessed by', $withoutSignatures);
        }
    }
}

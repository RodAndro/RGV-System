<?php

namespace Tests\Unit;

use App\Jobs\ProcessInventoryImport;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProcessInventoryImportPathTest extends TestCase
{
    public function test_legacy_relative_paths_resolve_from_the_local_disk(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('imports/legacy.csv', 'item_code,name');

        $path = $this->resolvePath(
            new ProcessInventoryImport(1, 'imports/legacy.csv', 'skip')
        );

        $this->assertSame(
            Storage::disk('local')->path('imports/legacy.csv'),
            $path
        );
    }

    public function test_missing_inventory_import_files_fail_explicitly(): void
    {
        Storage::fake('local');
        $job = new ProcessInventoryImport(1, 'imports/missing.csv', 'skip');
        $method = new \ReflectionMethod($job, 'resolveImportPath');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'The uploaded inventory file is missing from local storage.'
        );

        $method->invoke($job);
    }

    private function resolvePath(ProcessInventoryImport $job): string
    {
        return (new \ReflectionMethod($job, 'resolveImportPath'))->invoke($job);
    }
}

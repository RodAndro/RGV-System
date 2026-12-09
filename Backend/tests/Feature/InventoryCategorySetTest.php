<?php

namespace Tests\Feature;

use App\Imports\InventoryImport;
use App\Models\ImportLog;
use App\Models\Inventory;
use App\Models\InventoryCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class InventoryCategorySetTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_catalogue_contains_only_the_requested_categories(): void
    {
        $this->assertEqualsCanonicalizing(
            ['Official Materials', 'Tools', 'Supplies', 'Equipment'],
            InventoryCategory::active()->pluck('name')->all(),
        );
    }

    public function test_legacy_categories_are_trashed_and_inventory_is_reassigned(): void
    {
        $legacyCategories = [
            'materials' => 'official-materials',
            'office-supplies' => 'supplies',
            'electrical' => 'supplies',
            'plumbing' => 'supplies',
            'safety-equipment' => 'equipment',
            'asdasd' => 'supplies',
        ];
        $items = [];

        foreach ($legacyCategories as $slug => $targetSlug) {
            $category = InventoryCategory::create([
                'name' => ucfirst(str_replace('-', ' ', $slug)),
                'slug' => $slug,
                'is_active' => true,
            ]);
            $items[$slug] = Inventory::factory()->create([
                'item_code' => 'LEGACY-'.strtoupper(str_replace('-', '', $slug)),
                'category_id' => $category->id,
            ]);
        }

        $migration = require database_path('migrations/2026_12_03_000001_replace_inventory_categories.php');
        $migration->up();

        foreach ($legacyCategories as $slug => $targetSlug) {
            $legacyCategory = InventoryCategory::withTrashed()->where('slug', $slug)->firstOrFail();

            $this->assertSoftDeleted('inventory_categories', ['id' => $legacyCategory->id]);
            $this->assertSame($targetSlug, $items[$slug]->fresh()->category->slug);
        }

        $this->assertEqualsCanonicalizing(
            ['Official Materials', 'Tools', 'Supplies', 'Equipment'],
            InventoryCategory::active()->pluck('name')->all(),
        );
    }

    public function test_inventory_import_rejects_categories_outside_the_active_catalogue(): void
    {
        $log = ImportLog::create([
            'type' => 'inventory',
            'status' => 'processing',
        ]);
        $rows = new Collection([
            new Collection([
                'item_code' => 'UNKNOWN-CATEGORY-001',
                'name' => 'Unlisted Item',
                'category' => 'Custom Category',
                'quantity' => 1,
            ]),
        ]);

        (new InventoryImport($log->id))->collection($rows);

        $log->refresh();
        $this->assertSame(1, $log->failed_rows);
        $this->assertSame(0, $log->successful_rows);
        $this->assertDatabaseMissing('inventory_categories', ['slug' => 'custom-category']);
        $this->assertDatabaseMissing('inventories', ['item_code' => 'UNKNOWN-CATEGORY-001']);
    }
}

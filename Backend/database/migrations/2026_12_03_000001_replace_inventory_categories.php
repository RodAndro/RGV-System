<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $categories = [
            [
                'name' => 'Official Materials',
                'slug' => 'official-materials',
                'description' => 'Approved materials used in service operations.',
                'icon' => 'file-lines',
            ],
            [
                'name' => 'Tools',
                'slug' => 'tools',
                'description' => 'Hand and power tools used for service work.',
                'icon' => 'wrench',
            ],
            [
                'name' => 'Supplies',
                'slug' => 'supplies',
                'description' => 'Consumable and replenishable materials used in daily operations.',
                'icon' => 'boxes-stacked',
            ],
            [
                'name' => 'Equipment',
                'slug' => 'equipment',
                'description' => 'Durable equipment and machinery used to deliver services.',
                'icon' => 'gear',
            ],
        ];

        DB::transaction(function () use ($categories): void {
            $now = now();
            $targetIds = [];

            foreach ($categories as $category) {
                $existing = DB::table('inventory_categories')
                    ->where('slug', $category['slug'])
                    ->first();

                if ($existing) {
                    DB::table('inventory_categories')
                        ->where('id', $existing->id)
                        ->update([
                            ...$category,
                            'is_active' => true,
                            'deleted_at' => null,
                            'archived_at' => null,
                            'updated_at' => $now,
                        ]);
                    $targetIds[$category['slug']] = $existing->id;

                    continue;
                }

                $targetIds[$category['slug']] = DB::table('inventory_categories')->insertGetId([
                    ...$category,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $legacyCategoryTargets = [
                'materials' => 'official-materials',
                'office-materials' => 'official-materials',
                'office-supplies' => 'supplies',
                'electrical' => 'supplies',
                'plumbing' => 'supplies',
                'safety-equipment' => 'equipment',
            ];

            $legacyCategories = DB::table('inventory_categories')
                ->whereNotIn('slug', array_keys($targetIds))
                ->get();

            foreach ($legacyCategories as $legacyCategory) {
                $targetSlug = $legacyCategoryTargets[$legacyCategory->slug] ?? 'supplies';

                DB::table('inventories')
                    ->where('category_id', $legacyCategory->id)
                    ->update(['category_id' => $targetIds[$targetSlug]]);

                DB::table('inventory_categories')
                    ->where('id', $legacyCategory->id)
                    ->update([
                        'is_active' => false,
                        'deleted_at' => $legacyCategory->deleted_at ?? $now,
                        'updated_at' => $now,
                    ]);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Inventory category replacement is irreversible; restore from a database backup.');
    }
};

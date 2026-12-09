<?php

namespace Database\Seeders;

use App\Models\InventoryCategory;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Official Materials',
                'slug' => 'official-materials',
                'description' => 'Approved materials used in service operations.',
                'icon' => 'file-lines',
                'is_active' => true,
            ],
            [
                'name' => 'Tools',
                'slug' => 'tools',
                'description' => 'Hand and power tools used for service work.',
                'icon' => 'wrench',
                'is_active' => true,
            ],
            [
                'name' => 'Supplies',
                'slug' => 'supplies',
                'description' => 'Consumable and replenishable materials used in daily operations.',
                'icon' => 'boxes-stacked',
                'is_active' => true,
            ],
            [
                'name' => 'Equipment',
                'slug' => 'equipment',
                'description' => 'Durable equipment and machinery used to deliver services.',
                'icon' => 'gear',
                'is_active' => true,
            ],
        ];

        foreach ($categories as $category) {
            InventoryCategory::updateOrCreate(
                ['slug' => $category['slug']],
                $category
            );
        }
    }
}

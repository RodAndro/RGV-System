<?php

namespace Tests\Feature;

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithRoles;
use Tests\TestCase;

class AdminTrashArchiveAllViewTest extends TestCase
{
    use RefreshDatabase;
    use WithRoles;

    public function test_trash_all_view_lists_every_deleted_record_type(): void
    {
        $admin = $this->createAdmin();

        $booking = Booking::factory()->create([
            'reference_number' => 'BK-ALL-TRASH',
            'full_name' => 'Trash Booking Customer',
        ]);
        $booking->delete();

        $inventory = $this->createInventory([
            'item_code' => 'INV-ALL-TRASH',
            'name' => 'Trashed Drill',
        ]);
        $inventory->delete();

        $this->actingAs($admin)
            ->get(route('admin.trash.index'))
            ->assertOk()
            ->assertSee('All')
            ->assertSee('BK-ALL-TRASH')
            ->assertSee('Trash Booking Customer')
            ->assertSee('INV-ALL-TRASH')
            ->assertSee('Trashed Drill')
            ->assertSee('Booking')
            ->assertSee('Inventory')
            ->assertSee('Restore selected')
            ->assertSee('Archive selected')
            ->assertSee('Select all records on this page')
            ->assertSee('name="records[]"', false);

        $this->actingAs($admin)
            ->get(route('admin.trash.index', ['type' => 'all']))
            ->assertOk()
            ->assertSee('BK-ALL-TRASH')
            ->assertSee('INV-ALL-TRASH');
    }

    public function test_archives_all_view_lists_every_archived_record_type(): void
    {
        $admin = $this->createAdmin();

        $booking = Booking::factory()->create([
            'reference_number' => 'BK-ALL-ARCHIVE',
            'full_name' => 'Archived Booking Customer',
        ]);
        $booking->delete();
        $booking->forceFill(['archived_at' => now()])->save();

        $inventory = $this->createInventory([
            'item_code' => 'INV-ALL-ARCHIVE',
            'name' => 'Archived Drill',
        ]);
        $inventory->delete();
        $inventory->forceFill(['archived_at' => now()])->save();

        $this->actingAs($admin)
            ->get(route('admin.archives.index'))
            ->assertOk()
            ->assertSee('All')
            ->assertSee('BK-ALL-ARCHIVE')
            ->assertSee('Archived Booking Customer')
            ->assertSee('INV-ALL-ARCHIVE')
            ->assertSee('Archived Drill')
            ->assertSee('Booking')
            ->assertSee('Inventory');

        $this->actingAs($admin)
            ->get(route('admin.archives.index', ['type' => 'all']))
            ->assertOk()
            ->assertSee('BK-ALL-ARCHIVE')
            ->assertSee('INV-ALL-ARCHIVE');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithRoles;
use Tests\TestCase;

class AdminArchiveTest extends TestCase
{
    use RefreshDatabase;
    use WithRoles;

    public function test_admin_can_archive_a_trashed_record_and_unarchive_it(): void
    {
        $admin = $this->createAdmin();
        $booking = Booking::factory()->create(['reference_number' => 'BK-ARCHIVE-TEST']);
        $booking->delete();

        $this->actingAs($admin)
            ->get(route('admin.trash.index', ['type' => 'booking']))
            ->assertOk()
            ->assertSee('BK-ARCHIVE-TEST')
            ->assertSee('Archive');

        $this->actingAs($admin)
            ->post(route('admin.trash.archive', ['type' => 'booking', 'id' => $booking->id]))
            ->assertRedirect(route('admin.archives.index', ['type' => 'booking']))
            ->assertSessionHas('success');

        $booking->refresh();
        $this->assertSoftDeleted('bookings', ['id' => $booking->id]);
        $this->assertNotNull($booking->archived_at);

        $this->actingAs($admin)
            ->get(route('admin.archives.index', ['type' => 'booking']))
            ->assertOk()
            ->assertSee('BK-ARCHIVE-TEST')
            ->assertSee('Move to Trash');

        $this->actingAs($admin)
            ->get(route('admin.trash.index', ['type' => 'booking']))
            ->assertOk()
            ->assertDontSee('BK-ARCHIVE-TEST');

        $this->actingAs($admin)
            ->post(route('admin.archives.unarchive', ['type' => 'booking', 'id' => $booking->id]))
            ->assertRedirect(route('admin.trash.index', ['type' => 'booking']))
            ->assertSessionHas('success');

        $this->assertNull($booking->fresh()->archived_at);

        $this->actingAs($admin)
            ->get(route('admin.trash.index', ['type' => 'booking']))
            ->assertOk()
            ->assertSee('BK-ARCHIVE-TEST');
    }

    public function test_admin_can_restore_an_archived_record(): void
    {
        $admin = $this->createAdmin();
        $booking = Booking::factory()->create(['reference_number' => 'BK-ARCHIVE-RESTORE']);
        $booking->delete();
        $booking->forceFill(['archived_at' => now()])->save();

        $this->actingAs($admin)
            ->post(route('admin.archives.restore', ['type' => 'booking', 'id' => $booking->id]))
            ->assertSessionHas('success');

        $this->assertNotSoftDeleted('bookings', ['id' => $booking->id]);
        $this->assertNull($booking->fresh()->archived_at);
    }

    public function test_admin_can_bulk_restore_selected_record_types_from_trash(): void
    {
        $admin = $this->createAdmin();
        $booking = Booking::factory()->create(['reference_number' => 'BK-BULK-RESTORE']);
        $inventory = $this->createInventory(['item_code' => 'INV-BULK-RESTORE']);
        $booking->delete();
        $inventory->delete();

        $this->actingAs($admin)
            ->post(route('admin.trash.restore-selected'), [
                'filter' => 'all',
                'records' => [
                    'booking:'.$booking->id,
                    'inventory:'.$inventory->id,
                ],
            ])
            ->assertRedirect(route('admin.trash.index', ['type' => 'all']))
            ->assertSessionHas('success', '2 records restored successfully.');

        $this->assertNotSoftDeleted('bookings', ['id' => $booking->id]);
        $this->assertNotSoftDeleted('inventories', ['id' => $inventory->id]);
    }

    public function test_admin_can_bulk_archive_selected_record_types_from_trash(): void
    {
        $admin = $this->createAdmin();
        $booking = Booking::factory()->create(['reference_number' => 'BK-BULK-ARCHIVE']);
        $inventory = $this->createInventory(['item_code' => 'INV-BULK-ARCHIVE']);
        $booking->delete();
        $inventory->delete();

        $this->actingAs($admin)
            ->post(route('admin.trash.archive-selected'), [
                'filter' => 'all',
                'records' => [
                    'booking:'.$booking->id,
                    'inventory:'.$inventory->id,
                ],
            ])
            ->assertRedirect(route('admin.archives.index', ['type' => 'all']))
            ->assertSessionHas('success', '2 records archived successfully.');

        $this->assertSoftDeleted('bookings', ['id' => $booking->id]);
        $this->assertSoftDeleted('inventories', ['id' => $inventory->id]);
        $this->assertNotNull($booking->fresh()->archived_at);
        $this->assertNotNull($inventory->fresh()->archived_at);
    }

    public function test_bulk_archive_rolls_back_when_a_selected_record_is_not_in_trash(): void
    {
        $admin = $this->createAdmin();
        $booking = Booking::factory()->create(['reference_number' => 'BK-BULK-ROLLBACK']);
        $inventory = $this->createInventory(['item_code' => 'INV-BULK-ACTIVE']);
        $booking->delete();

        $this->actingAs($admin)
            ->post(route('admin.trash.archive-selected'), [
                'filter' => 'all',
                'records' => [
                    'booking:'.$booking->id,
                    'inventory:'.$inventory->id,
                ],
            ])
            ->assertNotFound();

        $this->assertSoftDeleted('bookings', ['id' => $booking->id]);
        $this->assertNull($booking->fresh()->archived_at);
        $this->assertNotSoftDeleted('inventories', ['id' => $inventory->id]);
    }

    public function test_archiving_requires_a_trashed_record(): void
    {
        $admin = $this->createAdmin();
        $booking = Booking::factory()->create(['reference_number' => 'BK-NOT-TRASHED']);

        $this->actingAs($admin)
            ->post(route('admin.trash.archive', ['type' => 'booking', 'id' => $booking->id]))
            ->assertNotFound();

        $this->assertNull($booking->fresh()->archived_at);
    }
}

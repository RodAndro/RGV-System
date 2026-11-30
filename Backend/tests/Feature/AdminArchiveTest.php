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

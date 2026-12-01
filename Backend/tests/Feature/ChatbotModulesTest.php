<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BackupMonitoring;
use App\Models\Booking;
use App\Models\BorrowRequest;
use App\Models\Inventory;
use App\Services\OllamaService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithRoles;
use Tests\TestCase;

class ChatbotModulesTest extends TestCase
{
    use RefreshDatabase;
    use WithRoles;

    private function offlineModel(): OllamaService
    {
        return new class extends OllamaService
        {
            public array $calls = [];

            public function __construct() {}

            public function generateFromConversation(array $messages, ?string $model = null): array
            {
                $this->calls[] = $messages;

                return ['success' => true, 'text' => 'The language model must not answer record questions.'];
            }
        };
    }

    public function test_cross_module_search_labels_matches_and_their_status(): void
    {
        $model = $this->offlineModel();
        $this->instance(OllamaService::class, $model);

        $admin = $this->createAdmin(['name' => 'System Admin']);
        $this->createEmployee(['name' => 'Rod Active', 'email' => 'rod.active@example.com']);
        $this->createEmployee(['name' => 'Rod Deactivated', 'email' => 'rod.inactive@example.com', 'is_active' => false]);

        Booking::factory()->create([
            'reference_number' => 'BK-ROD-001',
            'full_name' => 'Rod Customer',
            'status' => 'approved',
        ]);

        BorrowRequest::factory()->create([
            'request_number' => 'BR-ROD-001',
            'employee_id' => $admin->id,
            'status' => 'borrowed',
            'borrow_date' => Carbon::now()->subDays(3),
            'due_date' => Carbon::now()->addDays(3),
        ]);

        $this->createInventory(['item_code' => 'RGV-ROD', 'name' => 'Rod Drill']);

        $trashed = $this->createInventory(['item_code' => 'RGV-OLD', 'name' => 'Rod Archive']);
        $trashed->delete();

        $response = $this->actingAs($admin)
            ->postJson('/api/chatbot/query', ['message' => 'Is there any Rod in the records?']);

        $response->assertOk()
            ->assertJsonPath('sources.0', 'db:users')
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'Search results for "Rod"')
                && str_contains($text, '**Users**')
                && str_contains($text, '**Bookings**')
                && str_contains($text, '**Borrow requests**')
                && str_contains($text, '**Inventory**')
                && str_contains($text, 'Rod Active')
                && str_contains($text, 'Deactivated')
                && str_contains($text, 'BK-ROD-001')
                && str_contains($text, 'BR-ROD-001')
                && str_contains($text, 'Rod Drill')
                && str_contains($text, 'Rod Archive')
                && str_contains($text, 'In Trash')
                && ! str_contains($text, 'password')
                && ! str_contains($text, 'mfa_secret'));

        $this->assertSame([], $model->calls);
    }

    public function test_general_suggestion_questions_return_whole_module_answers(): void
    {
        $this->instance(OllamaService::class, $this->offlineModel());

        $admin = $this->createAdmin(['name' => 'System Admin']);
        $this->createEmployee(['name' => 'Maria Santos']);

        Booking::factory()->create(['reference_number' => 'BK-GENERAL-001', 'status' => 'pending']);
        BorrowRequest::factory()->create(['request_number' => 'BR-GENERAL-001', 'status' => 'pending']);
        $this->createInventory(['name' => 'General Drill']);
        $trashed = $this->createInventory(['name' => 'Trashed Drill']);
        $trashed->delete();

        $cases = [
            'Show all records' => ['System records overview', 'Users: 2', 'Work requests: 1', 'Borrow requests: 1', 'Inventory: 1 items', 'Trash: 1 records'],
            'List all users' => ['Users (2 found)', 'Maria Santos'],
            'List all requests' => ['Bookings (1 found)', 'BK-GENERAL-001', 'Borrow requests (1 found)', 'BR-GENERAL-001'],
            'List all work requests' => ['Bookings (1 found)', 'BK-GENERAL-001'],
            'List all borrow requests' => ['Borrow requests (1 found)', 'BR-GENERAL-001'],
            'List all inventory items' => ['Inventory items (1 found)', 'General Drill'],
            'Show all trashed records' => ['Trash and archives (1 records)', 'Trashed Drill'],
            'Show dashboard overview' => ['Dashboard snapshot', 'Pending work requests: 1'],
        ];

        foreach ($cases as $question => $expected) {
            $response = $this->actingAs($admin)->postJson('/api/chatbot/query', ['message' => $question]);

            $response->assertOk()->assertJsonPath('response', function (string $text) use ($expected, $question) {
                foreach ($expected as $needle) {
                    if (! str_contains($text, $needle)) {
                        fwrite(STDERR, "\nMissing '{$needle}' in case '{$question}':\n{$text}\n");

                        return false;
                    }
                }

                return true;
            });
        }
    }

    public function test_deactivated_users_query_returns_only_inactive_accounts(): void
    {
        $this->instance(OllamaService::class, $this->offlineModel());

        $admin = $this->createAdmin(['name' => 'System Admin']);
        $this->createEmployee(['name' => 'Active Ann', 'is_active' => true]);
        $this->createEmployee(['name' => 'Deactivated Dan', 'is_active' => false]);

        $this->actingAs($admin)
            ->postJson('/api/chatbot/query', ['message' => 'who is deactivated?'])
            ->assertOk()
            ->assertJsonPath('sources.0', 'db:users')
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'Deactivated users (1 found)')
                && str_contains($text, 'Deactivated Dan')
                && str_contains($text, 'Deactivated')
                && ! str_contains($text, 'Active Ann'));
    }

    public function test_date_range_borrow_follow_up_reuses_the_previous_range(): void
    {
        $this->instance(OllamaService::class, $this->offlineModel());

        $admin = $this->createAdmin(['name' => 'System Admin']);
        $employee = $this->createEmployee(['name' => 'Maria Santos']);
        $year = now()->year;

        BorrowRequest::factory()->create([
            'request_number' => 'BR-JAN-001',
            'employee_id' => $employee->id,
            'status' => 'borrowed',
            'borrow_date' => Carbon::create($year, 1, 12),
            'due_date' => Carbon::create($year, 1, 19),
        ]);
        BorrowRequest::factory()->create([
            'request_number' => 'BR-MAR-001',
            'employee_id' => $employee->id,
            'status' => 'borrowed',
            'borrow_date' => Carbon::create($year, 3, 12),
            'due_date' => Carbon::create($year, 3, 19),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/chatbot/query', ['message' => 'Show borrow requests from January to February'])
            ->assertOk()
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'BR-JAN-001')
                && ! str_contains($text, 'BR-MAR-001'));

        $this->postJson('/api/chatbot/query', ['message' => 'who borrowed on these dates?'])
            ->assertOk()
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'BR-JAN-001')
                && str_contains($text, 'Maria Santos')
                && ! str_contains($text, 'BR-MAR-001'));
    }

    public function test_client_sent_history_carries_date_range_without_server_state(): void
    {
        $this->instance(OllamaService::class, $this->offlineModel());

        $admin = $this->createAdmin(['name' => 'System Admin']);
        $employee = $this->createEmployee(['name' => 'Maria Santos']);
        $year = now()->year;

        BorrowRequest::factory()->create([
            'request_number' => 'BR-JAN-002',
            'employee_id' => $employee->id,
            'status' => 'borrowed',
            'borrow_date' => Carbon::create($year, 1, 15),
            'due_date' => Carbon::create($year, 1, 22),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/chatbot/query', [
                'message' => 'who borrowed on these dates?',
                'history' => [
                    ['role' => 'user', 'content' => 'Show borrow requests from January to February'],
                    ['role' => 'assistant', 'content' => 'Here are the borrow requests.'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'BR-JAN-002')
                && str_contains($text, 'Maria Santos'));
    }

    public function test_trash_query_lists_soft_deleted_and_archived_records(): void
    {
        $this->instance(OllamaService::class, $this->offlineModel());

        $admin = $this->createAdmin(['name' => 'System Admin']);

        $deleted = Booking::factory()->create(['reference_number' => 'BK-TRASH-001']);
        $deleted->delete();

        $archived = Booking::factory()->create(['reference_number' => 'BK-ARCHIVE-001']);
        $archived->delete();
        $archived->forceFill(['archived_at' => now()])->save();

        $this->actingAs($admin)
            ->postJson('/api/chatbot/query', ['message' => "What's in the trash?"])
            ->assertOk()
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'Trash and archives (2 records)')
                && str_contains($text, 'Booking: 2 (archived 1)')
                && str_contains($text, 'BK-TRASH-001')
                && str_contains($text, 'BK-ARCHIVE-001')
                && str_contains($text, 'In Trash')
                && str_contains($text, 'Archived'));
    }

    public function test_audit_log_query_finds_actor_event_and_changes(): void
    {
        $this->instance(OllamaService::class, $this->offlineModel());

        $admin = $this->createAdmin(['name' => 'Auditor Admin']);
        $inventory = $this->createInventory(['item_code' => 'RGV-AUDIT', 'name' => 'Impact Drill', 'quantity' => 4]);

        AuditLog::create([
            'user_id' => $admin->id,
            'event' => 'updated',
            'auditable_type' => Inventory::class,
            'auditable_id' => $inventory->id,
            'old_values' => ['quantity' => 4, 'password' => 'secret-value'],
            'new_values' => ['quantity' => 2],
            'ip_address' => '127.0.0.1',
            'url' => 'http://localhost/admin/inventories/'.$inventory->id,
        ]);

        $this->actingAs($admin)
            ->postJson('/api/chatbot/query', ['message' => 'who edited inventory item Impact Drill in audit logs?'])
            ->assertOk()
            ->assertJsonPath('sources.0', 'db:audit_logs')
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'Audit records for Impact Drill')
                && str_contains($text, 'Auditor Admin')
                && str_contains($text, 'updated')
                && str_contains($text, 'Inventory')
                && str_contains($text, 'quantity=2')
                && ! str_contains($text, 'secret-value'));
    }

    public function test_who_deleted_it_follow_up_uses_the_previous_entity_and_audit_log(): void
    {
        $this->instance(OllamaService::class, $this->offlineModel());

        $admin = $this->createAdmin(['name' => 'Auditor Admin']);
        $inventory = $this->createInventory(['item_code' => 'RGV-DELETE', 'name' => 'Broken Drill']);

        AuditLog::create([
            'user_id' => $admin->id,
            'event' => 'deleted',
            'auditable_type' => Inventory::class,
            'auditable_id' => $inventory->id,
            'old_values' => ['name' => 'Broken Drill'],
            'new_values' => [],
            'ip_address' => '127.0.0.1',
            'url' => 'http://localhost/admin/inventories/'.$inventory->id,
        ]);

        $this->actingAs($admin)
            ->postJson('/api/chatbot/query', ['message' => 'show item RGV-DELETE'])
            ->assertOk()
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'Inventory RGV-DELETE'));

        $this->postJson('/api/chatbot/query', ['message' => 'who deleted it?'])
            ->assertOk()
            ->assertJsonPath('sources.0', 'db:audit_logs')
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'Audit records for RGV-DELETE')
                && str_contains($text, 'Auditor Admin')
                && str_contains($text, 'deleted'));
    }

    public function test_inventory_category_listing_covers_inventory_categories(): void
    {
        $this->instance(OllamaService::class, $this->offlineModel());

        $admin = $this->createAdmin(['name' => 'System Admin']);
        $this->createInventory(['name' => 'Category Item']);

        $this->actingAs($admin)
            ->postJson('/api/chatbot/query', ['message' => 'show inventory categories'])
            ->assertOk()
            ->assertJsonPath('sources.0', 'db:inventory_categories')
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'Inventory categories (1 found)')
                && str_contains($text, 'Tools')
                && str_contains($text, 'items: 1'));
    }

    public function test_failed_backups_query_filters_by_week_and_status(): void
    {
        $this->instance(OllamaService::class, $this->offlineModel());

        $admin = $this->createAdmin(['name' => 'System Admin']);

        BackupMonitoring::create([
            'disk' => 'local',
            'status' => 'failed',
            'size_bytes' => 1048576,
            'message' => 'PostgreSQL client tools missing',
            'started_at' => now()->subDay(),
            'completed_at' => now()->subDay(),
        ]);

        BackupMonitoring::create([
            'disk' => 'local',
            'status' => 'completed',
            'size_bytes' => 2097152,
            'started_at' => now()->subHour(),
            'completed_at' => now()->subHour(),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/chatbot/query', ['message' => 'any failed backups this week?'])
            ->assertOk()
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'Backup activity from')
                && str_contains($text, 'Failed backups: 1')
                && str_contains($text, 'status: failed')
                && str_contains($text, 'PostgreSQL client tools missing'));
    }

    public function test_dashboard_kpis_report_pending_overdue_low_stock_and_backup_state(): void
    {
        $this->instance(OllamaService::class, $this->offlineModel());

        $admin = $this->createAdmin(['name' => 'System Admin']);
        $employee = $this->createEmployee(['name' => 'Maria Santos', 'is_active' => false]);

        Booking::factory()->create(['status' => 'pending', 'preferred_date' => now()->addDays(2)]);

        BorrowRequest::factory()->create([
            'employee_id' => $employee->id,
            'status' => 'approved',
            'borrow_date' => now()->subDays(10),
            'due_date' => now()->subDays(2),
        ]);

        $this->createInventory(['quantity' => 1, 'low_stock_threshold' => 5]);

        BackupMonitoring::create([
            'disk' => 'local',
            'status' => 'failed',
            'size_bytes' => 512000,
            'started_at' => now()->subDay(),
            'completed_at' => now()->subDay(),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/chatbot/query', ['message' => 'show the dashboard kpis'])
            ->assertOk()
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'Dashboard snapshot')
                && str_contains($text, 'Pending work requests: 1')
                && str_contains($text, 'Overdue borrow requests: 1')
                && str_contains($text, 'Low-stock alerts: 1')
                && str_contains($text, 'Deactivated users: 1')
                && str_contains($text, 'Failed backups (last 7 days): 1'));
    }

    public function test_follow_up_status_question_resolves_the_users_from_the_previous_search(): void
    {
        $this->instance(OllamaService::class, $this->offlineModel());

        $admin = $this->createAdmin(['name' => 'System Admin']);
        $this->createEmployee(['name' => 'Rod Active', 'is_active' => true]);
        $this->createEmployee(['name' => 'Rod Deactivated', 'is_active' => false]);

        $this->actingAs($admin)
            ->postJson('/api/chatbot/query', ['message' => 'Is there any Rod in the records?'])
            ->assertOk()
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'Rod Active')
                && str_contains($text, 'Rod Deactivated'));

        $this->postJson('/api/chatbot/query', ['message' => 'are any of them deactivated?'])
            ->assertOk()
            ->assertJsonPath('response', fn (string $text) => str_contains($text, 'Deactivated users (1 found)')
                && str_contains($text, 'Rod Deactivated')
                && ! str_contains($text, 'Rod Active'));
    }
}

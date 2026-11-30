<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BackupMonitoring;
use App\Models\Booking;
use App\Models\BorrowRequest;
use App\Models\Inventory;
use App\Models\InventoryCategory;
use App\Models\User;

/** Retrieves only the aggregate report facts exposed to the admin chatbot. */
class DatabaseRetrievalService
{
    /**
     * Read-only aggregate retrieval. No writes are performed here.
     */
    public function retrieve(string $pageType): array
    {
        return match ($pageType) {
            'bookings' => [
                'total_bookings' => Booking::query()->count(),
                'pending_bookings' => Booking::query()->where('status', 'pending')->count(),
                'approved_bookings' => Booking::query()->where('status', 'approved')->count(),
                'completed_bookings' => Booking::query()->where('status', 'completed')->count(),
                'rejected_bookings' => Booking::query()->where('status', 'rejected')->count(),
                'cancelled_bookings' => Booking::query()->where('status', 'cancelled')->count(),
            ],
            'inventory' => [
                'total_items' => Inventory::query()->count(),
                'available_items' => Inventory::query()->where('status', 'available')->count(),
                'borrowed_items' => Inventory::query()->where('status', 'borrowed')->count(),
                'maintenance_items' => Inventory::query()->where('status', 'maintenance')->count(),
                'damaged_items' => Inventory::query()->where('status', 'damaged')->count(),
                'total_quantity' => (int) Inventory::query()->sum('quantity'),
                'low_stock_items' => Inventory::query()->whereColumn('quantity', '<=', 'low_stock_threshold')->count(),
                'total_value' => (float) Inventory::query()->selectRaw('COALESCE(SUM(quantity * unit_cost), 0) as total_value')->value('total_value'),
                'out_of_stock' => Inventory::query()->where('quantity', 0)->count(),
            ],
            'borrow_requests' => [
                'total_requests' => BorrowRequest::query()->count(),
                'pending_requests' => BorrowRequest::query()->where('status', 'pending')->count(),
                'approved_requests' => BorrowRequest::query()->where('status', 'approved')->count(),
                'borrowed_items' => BorrowRequest::query()->where('status', 'borrowed')->count(),
                'returned_items' => BorrowRequest::query()->where('status', 'returned')->count(),
                'rejected_requests' => BorrowRequest::query()->where('status', 'rejected')->count(),
            ],
            'users' => [
                'total_users' => User::query()->count(),
                'active_users' => User::query()->where('is_active', true)->count(),
                'inactive_users' => User::query()->where('is_active', false)->count(),
                'admin_users' => User::role('admin')->count(),
                'employee_users' => User::role('employee')->count(),
                'users_today' => User::query()->whereDate('created_at', today())->count(),
            ],
            'dashboard' => [
                'total_bookings' => Booking::query()->count(),
                'pending_bookings' => Booking::query()->where('status', 'pending')->count(),
                'approved_bookings' => Booking::query()->where('status', 'approved')->count(),
                'total_inventory' => Inventory::query()->count(),
                'low_stock_items' => Inventory::query()->whereColumn('quantity', '<=', 'low_stock_threshold')->count(),
                'out_of_stock' => Inventory::query()->where('quantity', 0)->count(),
                'total_borrow_requests' => BorrowRequest::query()->count(),
                'pending_borrow_requests' => BorrowRequest::query()->where('status', 'pending')->count(),
                'overdue_borrow_requests' => BorrowRequest::query()
                    ->whereIn('status', ['approved', 'borrowed'])
                    ->whereDate('due_date', '<', today())
                    ->count(),
                'total_users' => User::query()->count(),
                'active_users' => User::query()->where('is_active', true)->count(),
                'inactive_users' => User::query()->where('is_active', false)->count(),
                'trashed_records' => Booking::onlyTrashed()->count()
                    + BorrowRequest::onlyTrashed()->count()
                    + Inventory::onlyTrashed()->count()
                    + InventoryCategory::onlyTrashed()->count(),
                'archived_records' => Booking::onlyTrashed()->whereNotNull('archived_at')->count()
                    + BorrowRequest::onlyTrashed()->whereNotNull('archived_at')->count()
                    + Inventory::onlyTrashed()->whereNotNull('archived_at')->count()
                    + InventoryCategory::onlyTrashed()->whereNotNull('archived_at')->count(),
                'latest_backup_status' => BackupMonitoring::query()->latest()->value('status') ?? 'no records',
                'failed_backups_7d' => BackupMonitoring::query()
                    ->where('status', 'failed')
                    ->where('created_at', '>=', now()->subDays(7))
                    ->count(),
                'audit_events_today' => AuditLog::query()->whereDate('created_at', today())->count(),
            ],
            'trash' => [
                'trashed_bookings' => Booking::onlyTrashed()->count(),
                'trashed_borrow_requests' => BorrowRequest::onlyTrashed()->count(),
                'trashed_inventories' => Inventory::onlyTrashed()->count(),
                'trashed_inventory_categories' => InventoryCategory::onlyTrashed()->count(),
                'archived_records' => Booking::onlyTrashed()->whereNotNull('archived_at')->count()
                    + BorrowRequest::onlyTrashed()->whereNotNull('archived_at')->count()
                    + Inventory::onlyTrashed()->whereNotNull('archived_at')->count()
                    + InventoryCategory::onlyTrashed()->whereNotNull('archived_at')->count(),
            ],
            'audit_logs' => [
                'total_audit_events' => AuditLog::query()->count(),
                'audit_events_today' => AuditLog::query()->whereDate('created_at', today())->count(),
                'failed_logins_today' => AuditLog::query()->where('event', 'failed login')->whereDate('created_at', today())->count(),
            ],
            'backups' => [
                'total_backups' => BackupMonitoring::query()->count(),
                'failed_backups' => BackupMonitoring::query()->where('status', 'failed')->count(),
                'failed_backups_7d' => BackupMonitoring::query()
                    ->where('status', 'failed')
                    ->where('created_at', '>=', now()->subDays(7))
                    ->count(),
                'latest_backup_status' => BackupMonitoring::query()->latest()->value('status') ?? 'no records',
            ],
            default => [
                'total_bookings' => Booking::query()->count(),
                'total_inventory' => Inventory::query()->count(),
                'total_borrow_requests' => BorrowRequest::query()->count(),
                'total_users' => User::query()->count(),
            ],
        };
    }

    public function sourceReference(string $pageType): string
    {
        return 'report:'.$pageType.':aggregate';
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BorrowRequest;
use App\Models\Inventory;
use App\Models\InventoryCategory;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TrashController extends Controller
{
    protected array $models = [
        'booking' => Booking::class,
        'borrow_request' => BorrowRequest::class,
        'inventory' => Inventory::class,
        'inventory_category' => InventoryCategory::class,
    ];

    public function index(Request $request)
    {
        $trashable = $this->counts(fn ($query) => $query->notArchived(), 'admin.trash.counts');

        $type = $request->get('type', 'all');

        if ($type === 'all') {
            $records = $this->combinedRecords(archived: false);
        } else {
            $modelClass = $this->models[$type] ?? null;
            $records = $modelClass
                ? $modelClass::onlyTrashed()->notArchived()->latest()->paginate(25)
                    ->through(fn ($record) => $this->recordRow($record, $type))
                : $this->paginateRows(collect());
        }

        $records->withQueryString();

        return view('admin.trash.index', compact('trashable', 'records', 'type'));
    }

    public function archives(Request $request)
    {
        $archivable = $this->counts(fn ($query) => $query->archived(), 'admin.archives.counts');

        $type = $request->get('type', 'all');

        if ($type === 'all') {
            $records = $this->combinedRecords(archived: true);
        } else {
            $modelClass = $this->models[$type] ?? null;
            $records = $modelClass
                ? $modelClass::onlyTrashed()->archived()->latest('archived_at')->paginate(25)
                    ->through(fn ($record) => $this->recordRow($record, $type))
                : $this->paginateRows(collect());
        }

        $records->withQueryString();

        return view('admin.archives.index', compact('archivable', 'records', 'type'));
    }

    public function restore(Request $request, string $type, int $id)
    {
        $modelClass = $this->models[$type] ?? null;
        if (!$modelClass) {
            return back()->with('error', 'Invalid record type.');
        }

        $record = $modelClass::onlyTrashed()->findOrFail($id);
        $record->forceFill(['archived_at' => null])->restore();
        $this->forgetCounts();

        return back()->with('success', 'Record restored successfully.');
    }

    public function archive(Request $request, string $type, int $id)
    {
        $modelClass = $this->models[$type] ?? null;
        if (!$modelClass) {
            return back()->with('error', 'Invalid record type.');
        }

        $record = $modelClass::onlyTrashed()->notArchived()->findOrFail($id);
        $record->archiveRecord();
        $this->forgetCounts();

        return redirect()
            ->route('admin.archives.index', ['type' => $type])
            ->with('success', 'Record archived successfully.');
    }

    public function unarchive(Request $request, string $type, int $id)
    {
        $modelClass = $this->models[$type] ?? null;
        if (!$modelClass) {
            return back()->with('error', 'Invalid record type.');
        }

        $record = $modelClass::onlyTrashed()->archived()->findOrFail($id);
        $record->unarchiveRecord();
        $this->forgetCounts();

        return redirect()
            ->route('admin.trash.index', ['type' => $type])
            ->with('success', 'Record moved back to trash.');
    }

    public function forceDelete(Request $request, string $type, int $id)
    {
        return back()->with('error', 'Permanent deletion has been disabled.');
    }

    public function forceDeleteSelected(Request $request, string $type)
    {
        return back()->with('error', 'Permanent deletion has been disabled.');
    }

    /**
     * @param  callable(\Illuminate\Database\Eloquent\Builder): void  $scope
     * @return array<string, int>
     */
    protected function counts(callable $scope, string $cacheKey): array
    {
        return Cache::remember($cacheKey, now()->addSeconds(20), function () use ($scope) {
            $booking = Booking::onlyTrashed();
            $borrowRequest = BorrowRequest::onlyTrashed();
            $inventory = Inventory::onlyTrashed();
            $inventoryCategory = InventoryCategory::onlyTrashed();

            $scope($booking);
            $scope($borrowRequest);
            $scope($inventory);
            $scope($inventoryCategory);

            $counts = DB::query()
                ->selectSub($booking->selectRaw('COUNT(*)'), 'bookings')
                ->selectSub($borrowRequest->selectRaw('COUNT(*)'), 'borrow_requests')
                ->selectSub($inventory->selectRaw('COUNT(*)'), 'inventories')
                ->selectSub($inventoryCategory->selectRaw('COUNT(*)'), 'inventory_categories')
                ->first();

            $byType = [
                'Booking' => (int) $counts->bookings,
                'Borrow Request' => (int) $counts->borrow_requests,
                'Inventory' => (int) $counts->inventories,
                'Inventory Category' => (int) $counts->inventory_categories,
            ];

            return ['All' => array_sum($byType)] + $byType;
        });
    }

    /**
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, array<string, mixed>>
     */
    protected function combinedRecords(bool $archived)
    {
        $rows = collect();

        foreach ($this->models as $type => $modelClass) {
            $query = $modelClass::onlyTrashed();
            $query = $archived ? $query->archived() : $query->notArchived();

            $query->orderByDesc($archived ? 'archived_at' : 'deleted_at')
                ->get()
                ->each(function ($record) use ($rows, $type) {
                    $rows->push($this->recordRow($record, $type));
                });
        }

        $sorted = $rows
            ->sortByDesc(fn (array $row) => $archived ? $row['archived_at'] : $row['deleted_at'])
            ->values();

        return $this->paginateRows($sorted);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    protected function paginateRows(Collection $rows, int $perPage = 25): LengthAwarePaginator
    {
        $page = Paginator::resolveCurrentPage();

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            [
                'path' => Paginator::resolveCurrentPath(),
                'query' => request()->query(),
            ]
        );
    }

    /**
     * @return array{id: int, type_key: string, type_label: string, title: string, deleted_at: mixed, archived_at: mixed}
     */
    protected function recordRow($record, string $type): array
    {
        $labels = [
            'booking' => 'Booking',
            'borrow_request' => 'Borrow Request',
            'inventory' => 'Inventory',
            'inventory_category' => 'Inventory Category',
        ];

        $title = match ($type) {
            'booking' => trim($record->reference_number.' — '.$record->full_name, ' —'),
            'borrow_request' => (string) $record->request_number,
            'inventory' => trim($record->item_code.' — '.$record->name, ' —'),
            'inventory_category' => (string) $record->name,
            default => 'Record #'.$record->id,
        };

        return [
            'id' => $record->id,
            'type_key' => $type,
            'type_label' => $labels[$type] ?? ucfirst(str_replace('_', ' ', $type)),
            'title' => $title,
            'deleted_at' => $record->deleted_at,
            'archived_at' => $record->archived_at,
        ];
    }

    protected function forgetCounts(): void
    {
        Cache::forget('admin.trash.counts');
        Cache::forget('admin.archives.counts');
    }
}

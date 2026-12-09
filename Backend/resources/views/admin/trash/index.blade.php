@extends('layouts.admin')

@section('title', 'Trash - Admin Dashboard')

@section('header', 'Trash')

@section('content')
<div class="p-8">

    <div class="section-header">
        <h2 class="section-title"><i class="fas fa-trash-restore"></i>Deleted Records</h2>
        <a href="{{ route('admin.archives.index') }}" class="btn-mantis-outline">
            <i class="fas fa-box-archive mr-1.5"></i>View Archives
        </a>
    </div>

    <div class="flex flex-wrap gap-2 mb-6">
        @foreach($trashable as $label => $count)
            <a href="{{ route('admin.trash.index', ['type' => \Illuminate\Support\Str::snake($label)]) }}"
               class="px-4 py-2 rounded-lg border-2 transition-all {{ $type === \Illuminate\Support\Str::snake($label) ? 'border-[#2563eb] bg-[#eff6ff] text-[#2563eb] font-semibold' : 'border-gray-200 text-gray-600 hover:border-gray-300' }}">
                {{ $label }}
                <span class="ml-1 px-2 py-0.5 rounded-full text-xs {{ $count > 0 ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-500' }}">{{ $count }}</span>
            </a>
        @endforeach
    </div>

    <div class="card-mantis overflow-hidden">
        <form action="{{ route('admin.trash.restore-selected') }}" method="POST" id="trash-bulk-form">
            @csrf
            <input type="hidden" name="filter" value="{{ $type }}">
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b border-gray-100">
                <span data-trash-selected-count role="status" aria-live="polite" class="text-sm text-gray-600">0 selected</span>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" formaction="{{ route('admin.trash.restore-selected') }}" data-trash-bulk-action class="inline-flex items-center px-3 py-1.5 border border-blue-200 bg-blue-50 text-[#2563eb] hover:bg-blue-100 rounded-lg font-medium transition-colors disabled:opacity-50">
                        <i class="fas fa-trash-restore mr-1"></i>Restore selected
                    </button>
                    <button type="submit" formaction="{{ route('admin.trash.archive-selected') }}" data-trash-bulk-action class="inline-flex items-center px-3 py-1.5 border border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100 rounded-lg font-medium transition-colors disabled:opacity-50">
                        <i class="fas fa-box-archive mr-1"></i>Archive selected
                    </button>
                </div>
            </div>
        </form>
        <table class="w-full border-collapse">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-700 border-b border-r border-gray-200">
                        <input type="checkbox" data-trash-select-all aria-label="Select all records on this page">
                    </th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-700 border-b border-r border-gray-200">Name/Title</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-700 border-b border-r border-gray-200">Type</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-700 border-b border-r border-gray-200">Deleted At</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-700 border-b border-gray-200">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($records as $record)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3 border-b border-r border-gray-100">
                            <input type="checkbox" form="trash-bulk-form" name="records[]" value="{{ $record['type_key'] }}:{{ $record['id'] }}" data-trash-record aria-label="Select {{ $record['type_label'] }}: {{ $record['title'] }}">
                        </td>
                        <td class="px-4 py-3 border-b border-r border-gray-100 text-sm font-medium text-gray-800">
                            {{ $record['title'] }}
                        </td>
                        <td class="px-4 py-3 border-b border-r border-gray-100 text-sm text-gray-600">{{ $record['type_label'] }}</td>
                        <td class="px-4 py-3 border-b border-r border-gray-100 text-sm text-gray-500">{{ $record['deleted_at']?->format('M d, Y - g:i A') }}</td>
                        <td class="px-4 py-3 border-b border-gray-100 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <form action="{{ route('admin.trash.restore', ['type' => $record['type_key'], 'id' => $record['id']]) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-blue-200 bg-blue-50 text-[#2563eb] hover:bg-blue-100 hover:text-[#1d4ed8] rounded-lg font-medium transition-colors">
                                        <i class="fas fa-trash-restore mr-1"></i>Restore
                                    </button>
                                </form>
                                <form action="{{ route('admin.trash.archive', ['type' => $record['type_key'], 'id' => $record['id']]) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100 hover:text-amber-800 rounded-lg font-medium transition-colors">
                                        <i class="fas fa-box-archive mr-1"></i>Archive
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-12 text-center text-gray-500">
                            <div class="flex flex-col items-center justify-center gap-3">
                                <i class="fas fa-trash-alt text-gray-300 text-4xl"></i>
                                <span>No deleted records of this type.</span>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        @if($records->hasPages())
            <div class="px-6 py-4 border-t border-gray-100">
                {{ $records->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const selectAll = document.querySelector('[data-trash-select-all]');
        const records = Array.from(document.querySelectorAll('[data-trash-record]'));
        const selectedCount = document.querySelector('[data-trash-selected-count]');
        const actions = document.querySelectorAll('[data-trash-bulk-action]');

        if (!selectAll || !selectedCount) {
            return;
        }

        const updateSelection = () => {
            const selected = records.filter((record) => record.checked).length;
            selectedCount.textContent = `${selected} selected`;
            selectAll.checked = records.length > 0 && selected === records.length;
            selectAll.indeterminate = selected > 0 && selected < records.length;
            actions.forEach((action) => {
                action.disabled = selected === 0;
            });
        };

        selectAll.addEventListener('change', () => {
            records.forEach((record) => {
                record.checked = selectAll.checked;
            });
            updateSelection();
        });

        records.forEach((record) => record.addEventListener('change', updateSelection));
        updateSelection();
    });
</script>
@endpush

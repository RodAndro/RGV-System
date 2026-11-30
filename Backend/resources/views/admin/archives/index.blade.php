@extends('layouts.admin')

@section('title', 'Archives - Admin Dashboard')

@section('header', 'Archives')

@section('content')
<div class="p-8">

    <div class="section-header">
        <h2 class="section-title"><i class="fas fa-box-archive"></i>Archived Records</h2>
        <a href="{{ route('admin.trash.index') }}" class="btn-mantis-outline">
            <i class="fas fa-trash-restore mr-1.5"></i>Back to Trash
        </a>
    </div>

    <div class="flex flex-wrap gap-2 mb-6">
        @foreach($archivable as $label => $count)
            <a href="{{ route('admin.archives.index', ['type' => \Illuminate\Support\Str::snake($label)]) }}"
               class="px-4 py-2 rounded-lg border-2 transition-all {{ $type === \Illuminate\Support\Str::snake($label) ? 'border-[#2563eb] bg-[#eff6ff] text-[#2563eb] font-semibold' : 'border-gray-200 text-gray-600 hover:border-gray-300' }}">
                {{ $label }}
                <span class="ml-1 px-2 py-0.5 rounded-full text-xs {{ $count > 0 ? 'bg-amber-100 text-amber-700' : 'bg-gray-100 text-gray-500' }}">{{ $count }}</span>
            </a>
        @endforeach
    </div>

    <div class="card-mantis overflow-hidden">
        <table class="w-full border-collapse">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-700 border-b border-r border-gray-200">Name/Title</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-700 border-b border-r border-gray-200">Type</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-700 border-b border-r border-gray-200">Archived At</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-700 border-b border-gray-200">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($records as $record)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3 border-b border-r border-gray-100 text-sm font-medium text-gray-800">
                            {{ $record['title'] }}
                        </td>
                        <td class="px-4 py-3 border-b border-r border-gray-100 text-sm text-gray-600">{{ $record['type_label'] }}</td>
                        <td class="px-4 py-3 border-b border-r border-gray-100 text-sm text-gray-500">{{ $record['archived_at']?->format('M d, Y - g:i A') }}</td>
                        <td class="px-4 py-3 border-b border-gray-100 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <form action="{{ route('admin.archives.restore', ['type' => $record['type_key'], 'id' => $record['id']]) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-blue-200 bg-blue-50 text-[#2563eb] hover:bg-blue-100 hover:text-[#1d4ed8] rounded-lg font-medium transition-colors">
                                        <i class="fas fa-trash-restore mr-1"></i>Restore
                                    </button>
                                </form>
                                <form action="{{ route('admin.archives.unarchive', ['type' => $record['type_key'], 'id' => $record['id']]) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-gray-200 bg-gray-50 text-gray-600 hover:bg-gray-100 hover:text-gray-800 rounded-lg font-medium transition-colors">
                                        <i class="fas fa-arrow-rotate-left mr-1"></i>Move to Trash
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-6 py-12 text-center text-gray-500">
                            <div class="flex flex-col items-center justify-center gap-3">
                                <i class="fas fa-box-archive text-gray-300 text-4xl"></i>
                                <span>No archived records of this type.</span>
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

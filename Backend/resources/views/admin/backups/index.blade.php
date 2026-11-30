@extends('layouts.admin')

@section('title', 'Backups')

@section('header', 'Backups')

@section('content')
<div class="p-4 md:p-8 space-y-6">
    @if($errors->any())
        <div class="rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 p-4 text-red-700 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <section class="card-mantis p-6">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <h1 class="text-2xl font-semibold text-gray-800 dark:text-gray-100">Backups</h1>
            <div class="flex flex-wrap gap-2">
                <button type="button" @click="$dispatch('open-modal', 'backup-settings')" class="btn-mantis-outline px-4 py-2 text-sm">
                    <i class="fas fa-cog mr-1"></i>Settings
                </button>
                <button type="button" @click="$dispatch('open-modal', 'backup-run')" class="btn-mantis px-4 py-2 text-sm">
                    <i class="fas fa-database mr-1"></i>Create Backup
                </button>
                <button type="button" @click="$dispatch('open-modal', 'backup-export')" class="rounded-lg border border-[#2563eb] px-3 py-2 text-xs font-medium text-[#2563eb] hover:bg-[#eff6ff] dark:hover:bg-blue-900/20 transition-colors">
                    <i class="fas fa-file-export mr-1"></i>Export ZIP
                </button>
                <button type="button" @click="$dispatch('open-modal', 'clear-backup-records')" class="rounded-lg bg-red-50 dark:bg-red-900/20 px-3 py-2 text-xs font-medium text-red-600 dark:text-red-400 hover:bg-red-100 dark:hover:bg-red-900/40 transition-colors">
                    <i class="fas fa-trash mr-1"></i>Clear All
                </button>
            </div>
        </div>

        @if(isset($retention))
        <div class="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-lg p-4 text-sm text-blue-800 dark:text-blue-300">
            <i class="fas fa-info-circle mr-2"></i>
            <strong>Retention Policy:</strong>
            Keep all backups for {{ $retention['keep_all_backups_for_days'] }} day(s),
            daily for {{ $retention['keep_daily_backups_for_days'] }} days,
            weekly for {{ $retention['keep_weekly_backups_for_weeks'] }} weeks,
            monthly for {{ $retention['keep_monthly_backups_for_months'] }} months,
            yearly for {{ $retention['keep_yearly_backups_for_years'] }} years.
            Auto-cleanup runs daily at 3:30 AM.
        </div>
        @endif
    </section>

    <section class="card-mantis p-6">
        <div class="section-header">
            <h2 class="section-title"><i class="fas fa-upload"></i>Import Backup</h2>
        </div>
        <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">Restore a ZIP containing one SQL file. This replaces the current public database contents.</p>
        <button type="button" @click="$dispatch('open-modal', 'restore-backup')" class="btn-mantis px-4 py-2 text-sm"><i class="fas fa-upload mr-1"></i>Import and Restore</button>
    </section>

    <section class="card-mantis overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-3 border-b border-gray-100 dark:border-gray-700">
            <span class="text-sm text-gray-500 dark:text-gray-400">Showing {{ $backups->count() }} of {{ $backups->total() }} backups</span>
            <x-per-page-selector />
        </div>
        <div class="overflow-x-auto">
        <table class="w-full border-collapse text-sm">
            <thead class="bg-gradient-to-r from-[#eff6ff] to-white dark:from-gray-800 dark:to-gray-900">
                <tr class="text-left text-xs font-semibold text-gray-700 dark:text-gray-300 uppercase">
                    <th class="px-4 py-3 border-b border-r border-gray-200 dark:border-gray-700">Date</th>
                    <th class="px-4 py-3 border-b border-r border-gray-200 dark:border-gray-700">Disk</th>
                    <th class="px-4 py-3 border-b border-r border-gray-200 dark:border-gray-700">Status</th>
                    <th class="px-4 py-3 border-b border-r border-gray-200 dark:border-gray-700">Size</th>
                    <th class="px-4 py-3 border-b border-r border-gray-200 dark:border-gray-700">Checksum</th>
                    <th class="px-4 py-3 border-b border-r border-gray-200 dark:border-gray-700">Message</th>
                    <th class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($backups as $backup)
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors">
                        <td class="px-4 py-3 border-b border-r border-gray-100 dark:border-gray-700 text-xs text-gray-700 dark:text-gray-300">
                            {{ $backup->created_at?->format('M d, Y - g:i A') }}
                            @if($backup->completed_at)
                                <span class="block text-[11px] text-gray-400">finished {{ $backup->completed_at->format('M d, Y - g:i A') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 border-b border-r border-gray-100 dark:border-gray-700 text-xs text-gray-700 dark:text-gray-300">{{ $backup->disk }}</td>
                        <td class="px-4 py-3 border-b border-r border-gray-100 dark:border-gray-700">
                            @if($backup->status === 'success')
                                <span class="badge-mantis-success">Success</span>
                            @elseif($backup->status === 'failed')
                                <span class="badge-mantis-danger">Failed</span>
                            @elseif($backup->status === 'expired')
                                <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">Expired</span>
                            @elseif($backup->status === 'processing' || $backup->status === 'queued')
                                <span class="badge-mantis-warning">{{ ucfirst($backup->status) }}</span>
                            @else
                                {{ $backup->status }}
                            @endif
                        </td>
                        <td class="px-4 py-3 border-b border-r border-gray-100 dark:border-gray-700 text-xs text-gray-700 dark:text-gray-300">{{ $backup->size_formatted }}</td>
                        <td class="px-4 py-3 border-b border-r border-gray-100 dark:border-gray-700 text-xs">
                            @if($backup->checksum)
                                @php $verifyResult = $backup->verifyChecksum(); @endphp
                                @if($verifyResult === true)
                                    <span class="text-green-600 dark:text-green-400"><i class="fas fa-check-circle"></i> Valid</span>
                                @elseif($verifyResult === false)
                                    <span class="text-red-600 dark:text-red-400"><i class="fas fa-times-circle"></i> Mismatch</span>
                                @else
                                    <span class="text-gray-400">{{ substr($backup->checksum, 0, 8) }}...</span>
                                @endif
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td title="{{ $backup->message }}" class="px-4 py-3 border-b border-r border-gray-100 dark:border-gray-700 text-xs text-gray-700 dark:text-gray-300">{{ Str::limit($backup->message, 140) }}</td>
                        <td class="px-4 py-3 border-b border-gray-100 dark:border-gray-700 text-xs">
                            @if($backup->checksum && $backup->file_path)
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('admin.backups.download', $backup) }}" class="text-[#2563eb] hover:text-[#1d4ed8] font-medium">
                                        <i class="fas fa-download mr-1"></i>Download
                                    </a>
                                    <form method="POST" action="{{ route('admin.backups.verify', $backup) }}" class="inline">
                                        @csrf
                                        <button class="text-[#1e40af] hover:underline">
                                            <i class="fas fa-shield-halved mr-1"></i>Verify
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-6 py-12 text-center text-gray-500 dark:text-gray-400">No backup records found.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
        <div class="px-6 py-4 border-t border-gray-100 dark:border-gray-700">
            {{ $backups->links() }}
        </div>
    </section>
</div>
<x-confirm-action-modal name="backup-settings" action="{{ route('admin.backups.settings.verify') }}" title="Open Backup Settings" message="Enter your password to open backup settings." confirmText="Open Settings" icon="fa-cog" passwordRequired confirmationKey="backup-settings" :show="$errors->has('password') && old('_confirmation_action') === 'backup-settings'" />
<x-confirm-action-modal name="backup-run" action="{{ route('admin.backups.run') }}" title="Create Backup" message="Enter your password to create a new database backup." confirmText="Create Backup" icon="fa-database" passwordRequired confirmationKey="backup-run" :show="$errors->has('password') && old('_confirmation_action') === 'backup-run'" />
<x-confirm-action-modal name="backup-export" action="{{ route('admin.backups.export') }}" title="Export Backup ZIP" message="Enter your password to create and download a backup ZIP." confirmText="Export ZIP" icon="fa-file-export" passwordRequired confirmationKey="backup-export" :show="$errors->has('password') && old('_confirmation_action') === 'backup-export'" />
<x-confirm-action-modal name="clear-backup-records" action="{{ route('admin.backups.clear-all') }}" title="Clear All Backups" message="Enter your password to delete all backup records. This action cannot be undone." confirmText="Clear All Backups" icon="fa-trash" passwordRequired confirmationKey="backup-clear" :show="$errors->has('password') && old('_confirmation_action') === 'backup-clear'" />
<x-confirm-action-modal name="restore-backup" action="{{ route('admin.backups.import') }}" title="Confirm Database Restore" message="Restoring this backup replaces the current database contents. Choose the backup ZIP to continue." confirmText="Import and Restore" icon="fa-upload" enctype="multipart/form-data" confirmClass="bg-red-600 hover:bg-red-700">
    <label for="backup-file" class="block text-sm font-semibold text-gray-700 mb-2">Backup ZIP</label>
    <input id="backup-file" name="file" type="file" accept=".zip,application/zip" required class="block w-full rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700">
</x-confirm-action-modal>
@endsection

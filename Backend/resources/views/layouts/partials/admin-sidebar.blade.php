<aside class="w-72 bg-[#0f6f9d] border-r border-[#0a5c83] h-full shadow-xl flex flex-col transition-colors duration-300">
    <div class="px-4 pt-4 pb-2 flex-1 overflow-y-auto">
        <div class="flex items-center justify-between gap-2 mb-4">
            <div class="flex items-center min-w-0">
                <img src="{{ asset('images/RGV-Logo.png') }}" alt="RGV Multi-Tech Services logo" class="w-10 h-10 rounded-lg object-cover shadow-lg shadow-blue-500/20 flex-shrink-0">
                <span class="font-bold text-base text-white ml-2 truncate transition-colors">RGV Multi-Tech Services</span>
            </div>
            @include('layouts.partials.sidebar-hide-button')
        </div>
        <nav aria-label="Admin Navigation" class="space-y-0.5" x-data="{
            workRequestCount: 0,
            borrowRequestCount: 0,
            init() {
                window.addEventListener('rgv-notifications-updated', (event) => {
                    const updates = event.detail.request_updates || {};
                    this.workRequestCount = Number(updates.work_request_count || 0);
                    this.borrowRequestCount = Number(updates.borrow_request_count || 0);
                });
            }
        }">
            <a href="{{ route('admin.dashboard') }}" class="sidebar-link-mantis {{ request()->routeIs('admin.dashboard') ? 'sidebar-link-active-mantis' : '' }}" aria-current="{{ request()->routeIs('admin.dashboard') ? 'page' : 'false' }}">
                <i class="fas fa-tachometer-alt mr-3 w-5" aria-hidden="true"></i>Dashboard
            </a>

            <div class="nav-section-title">Management</div>

            <div class="nav-section">
                <a href="{{ route('admin.bookings.index') }}" class="sidebar-link-mantis {{ request()->routeIs('admin.bookings.*') ? 'sidebar-link-active-mantis' : '' }}">
                    <i class="fas fa-calendar-alt mr-3 w-5"></i>Work Request
                    <span x-cloak x-show="workRequestCount > 0" x-text="workRequestCount" class="ml-auto flex h-5 min-w-[1.25rem] items-center justify-center rounded-full bg-red-500 px-1 text-[11px] font-bold leading-none text-white" role="status" aria-label="Unseen work request updates"></span>
                </a>
            </div>

            <div class="nav-section">
                <a href="{{ route('admin.inventories.index') }}" class="sidebar-link-mantis {{ request()->routeIs('admin.inventories.*') ? 'sidebar-link-active-mantis' : '' }}">
                    <i class="fas fa-boxes mr-3 w-5"></i>Inventory
                </a>
            </div>

            <div class="nav-section">
                <a href="{{ route('admin.borrow-requests.index') }}" class="sidebar-link-mantis {{ request()->routeIs('admin.borrow-requests.*') ? 'sidebar-link-active-mantis' : '' }}">
                    <i class="fas fa-hand-holding mr-3 w-5"></i>Borrow Requests
                    <span x-cloak x-show="borrowRequestCount > 0" x-text="borrowRequestCount" class="ml-auto flex h-5 min-w-[1.25rem] items-center justify-center rounded-full bg-red-500 px-1 text-[11px] font-bold leading-none text-white" role="status" aria-label="Unseen borrow request updates"></span>
                </a>
            </div>

            <div class="nav-section-title">Administration</div>

            <div class="nav-section">
                <a href="{{ route('admin.users.index') }}" class="sidebar-link-mantis {{ request()->routeIs('admin.users.*') ? 'sidebar-link-active-mantis' : '' }}">
                    <i class="fas fa-users mr-3 w-5"></i>Users
                </a>
            </div>

            <div class="nav-section">
                <a href="{{ route('admin.reports.index') }}" class="sidebar-link-mantis {{ request()->routeIs('admin.reports.*') ? 'sidebar-link-active-mantis' : '' }}">
                    <i class="fas fa-chart-bar mr-3 w-5"></i>Reports
                </a>
            </div>

            <div class="nav-section-title">System</div>

            <div class="nav-section">
                <a href="{{ route('admin.trash.index') }}" class="sidebar-link-mantis {{ request()->routeIs('admin.trash.*') ? 'sidebar-link-active-mantis' : '' }}">
                    <i class="fas fa-trash-restore mr-3 w-5"></i>Trash
                </a>
            </div>

            <div class="nav-section">
                <a href="{{ route('admin.audit.index') }}" class="sidebar-link-mantis {{ request()->routeIs('admin.audit.*') ? 'sidebar-link-active-mantis' : '' }}">
                    <i class="fas fa-history mr-3 w-5"></i>Audit Logs
                </a>
                <a href="{{ route('admin.backups.index') }}" class="sidebar-link-mantis pl-12 {{ request()->routeIs('admin.backups.*') ? 'sidebar-link-active-mantis' : '' }}">
                    <i class="fas fa-database mr-3 w-5"></i>Backups
                </a>
            </div>
        </nav>
    </div>
    <div class="flex-shrink-0 p-4 border-t border-gray-100 dark:border-gray-800">
        @if(session()->has('impersonate.original_id'))
            <button type="button" disabled aria-disabled="true" title="Stop impersonating to return to your account" class="flex items-center px-4 py-3 text-white/50 rounded-xl w-full text-left font-medium cursor-not-allowed">
                <i class="fas fa-sign-out-alt mr-3 w-5 text-white/50" aria-hidden="true"></i>Logout
            </button>
        @else
            <button type="button" @click="$dispatch('open-modal', 'confirm-sidebar-logout')" class="flex items-center px-4 py-3 text-white hover:bg-white/10 rounded-xl transition-all duration-300 w-full text-left font-medium" aria-label="Log out">
                <i class="fas fa-sign-out-alt mr-3 w-5 text-white" aria-hidden="true"></i>Logout
            </button>
        @endif
    </div>
</aside>
@unless(session()->has('impersonate.original_id'))
    <x-confirm-action-modal name="confirm-sidebar-logout" action="{{ route('logout') }}" title="Confirm Logout" message="Are you sure you want to log out?" confirmText="Log Out" icon="fa-sign-out-alt" />
@endunless

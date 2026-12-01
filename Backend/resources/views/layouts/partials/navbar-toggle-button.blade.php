<button
    type="button"
    data-navbar-toggle
    @click="toggleNavbar()"
    :aria-expanded="isNavbarVisible.toString()"
    :aria-label="navbarToggleLabel"
    :title="navbarToggleLabel"
    class="inline-flex items-center justify-center text-white/90 hover:text-white hover:bg-white/10 rounded-lg p-2 mr-2.5 flex-shrink-0 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-white/40"
>
    <i class="fas fa-bars text-xl" aria-hidden="true"></i>
</button>

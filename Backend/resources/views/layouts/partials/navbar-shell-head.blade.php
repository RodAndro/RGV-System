<script>
    (function () {
        try {
            if (localStorage.getItem('navbarHidden') === 'true') {
                document.documentElement.classList.add('navbar-hidden');
            }
        } catch (e) {}

        window.rgvDashboardShell = function () {
            return {
                sidebarOpen: false,
                navbarHidden: false,
                desktop: window.innerWidth >= 1024,
                init() {
                    try {
                        this.navbarHidden = localStorage.getItem('navbarHidden') === 'true';
                    } catch (e) {
                        this.navbarHidden = false;
                    }
                    document.documentElement.classList.toggle('navbar-hidden', this.navbarHidden);
                    window.addEventListener('resize', () => {
                        this.desktop = window.innerWidth >= 1024;
                    });
                },
                get isNavbarVisible() {
                    return this.desktop ? !this.navbarHidden : this.sidebarOpen;
                },
                get navbarToggleLabel() {
                    return this.isNavbarVisible ? 'Hide Navbar' : 'Show Navbar';
                },
                setNavbarHidden(hidden) {
                    this.navbarHidden = hidden;
                    try {
                        localStorage.setItem('navbarHidden', hidden ? 'true' : 'false');
                    } catch (e) {}
                    document.documentElement.classList.toggle('navbar-hidden', hidden);
                },
                toggleNavbar() {
                    if (this.desktop) {
                        this.setNavbarHidden(!this.navbarHidden);
                    } else {
                        this.sidebarOpen = !this.sidebarOpen;
                    }
                },
                hideNavbar() {
                    if (this.desktop) {
                        this.setNavbarHidden(true);
                    } else {
                        this.sidebarOpen = false;
                    }
                },
            };
        };
    })();
</script>
<style>
    .app-sidebar {
        transition: transform 0.3s ease, visibility 0.3s ease;
    }
    .app-sidebar-spacer {
        transition: width 0.3s ease;
    }
    @media (min-width: 1024px) {
        html:not(.navbar-hidden) .app-sidebar {
            transform: translateX(0);
        }
        html.navbar-hidden .app-sidebar {
            transform: translateX(-100%);
            visibility: hidden;
            pointer-events: none;
        }
        html:not(.navbar-hidden) .app-sidebar-spacer {
            width: 18rem;
        }
        html.navbar-hidden .app-sidebar-spacer {
            width: 0;
        }
    }
</style>

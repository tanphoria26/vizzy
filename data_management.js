
document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('vizzySidebar');
    const menuToggle = document.getElementById('menuToggle');
    const sidebarClose = document.getElementById('sidebarClose');
    const overlay = document.getElementById('sidebarOverlay');

    if (!sidebar) return;

    function openSidebar() {
        sidebar.classList.add('sidebar-open');
        overlay?.classList.add('overlay-visible');
        document.body.classList.add('sidebar-active');
    }

    function closeSidebar() {
        sidebar.classList.remove('sidebar-open');
        overlay?.classList.remove('overlay-visible');
        document.body.classList.remove('sidebar-active');
    }

    menuToggle?.addEventListener('click', function () {
        if (sidebar.classList.contains('sidebar-open')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    });

    sidebarClose?.addEventListener('click', closeSidebar);
    overlay?.addEventListener('click', closeSidebar);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSidebar();
        }
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 900) {
            closeSidebar();
        }
    });

    // Small entrance animation for content cards
    const cards = document.querySelectorAll(
        '.content-card, .mini-card, .dataset-card'
    );

    cards.forEach(function (card, index) {
        card.style.animationDelay = `${Math.min(index * 70, 350)}ms`;
        card.classList.add('vizzy-animate-in');
    });
});

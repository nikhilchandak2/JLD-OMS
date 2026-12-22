(() => {
    const sidebar = document.getElementById('appMainNav');
    const toggle = document.getElementById('omsToggle');
    const desktop = window.matchMedia('(min-width: 1200px)');
    const key = 'oms.sidebar.collapsed';

    function setCollapsed(collapsed) {
        document.body.classList.toggle('oms-collapsed', collapsed);
        toggle.setAttribute('aria-expanded', String(!collapsed));
        toggle.title = collapsed ? 'Show sidebar' : 'Hide sidebar';
    }

    // Only the layout preference is stored, never filters, company or business data.
    let collapsed = false;
    try { collapsed = localStorage.getItem(key) === '1'; } catch { /* Storage is optional. */ }
    setCollapsed(collapsed);
    toggle.addEventListener('click', () => {
        collapsed = !collapsed;
        setCollapsed(collapsed);
        if (!collapsed) revealCurrent();
        else revealDispatchTab();
        try { localStorage.setItem(key, collapsed ? '1' : '0'); } catch { /* Current page only. */ }
        window.dispatchEvent(new Event('resize'));
    });

    desktop.addEventListener('change', () => {
        if (desktop.matches) window.bootstrap?.Offcanvas.getInstance(sidebar)?.hide();
    });
    const current = sidebar.querySelector('[aria-current="page"]');
    function revealCurrent() {
        const menu = sidebar.querySelector('.oms-menu');
        if (current && current.offsetTop + current.offsetHeight > menu.clientHeight) {
            menu.scrollTop = current.offsetTop - menu.clientHeight / 2;
        }
    }
    if (desktop.matches) revealCurrent();
    sidebar.addEventListener('shown.bs.offcanvas', revealCurrent);
    function revealDispatchTab() {
        const tab = document.querySelector('.dispatch-tabs [aria-current="page"]');
        if (tab) tab.parentElement.scrollLeft = tab.offsetLeft - tab.parentElement.offsetLeft - 16;
    }
    document.addEventListener('DOMContentLoaded', revealDispatchTab);
})();

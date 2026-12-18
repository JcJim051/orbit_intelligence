export function mountDashboardFrames(scope = document) {
    scope.querySelectorAll('[data-looker-frame]').forEach(frame => {
        const container = frame.closest('[data-dashboard-container]');
        if (!container) return;
        frame.addEventListener('load', () => {
            container.classList.add('is-loaded');
            container.querySelector('[data-dashboard-loader]')?.setAttribute('hidden', '');
        }, { once: true });
        const expand = container.previousElementSibling?.querySelector('[data-dashboard-expand]');
        if (expand && typeof container.requestFullscreen === 'function' && frame.ownerDocument.fullscreenEnabled) {
            expand.hidden = false;
            expand.addEventListener('click', () => {
                container.requestFullscreen().catch(() => { expand.hidden = true; });
            });
        }
    });
}

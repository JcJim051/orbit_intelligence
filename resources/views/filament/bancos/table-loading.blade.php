<div
    class="bank-table-loading"
    data-bank-table-loading
    wire:loading.delay.flex
    wire:target="gotoPage,nextPage,previousPage,setPage,tableRecordsPerPage,tableSearch,tableFilters,tableSort,activeTab,callMountedAction"
    role="status"
    aria-live="polite"
    aria-atomic="true"
    style="display: none; pointer-events: none"
>
    <span class="navigation-spinner" aria-hidden="true"></span>
    <span class="bank-table-loading-message">Cargando contenido…</span>
</div>

<div
    class="bank-table-loading"
    data-bank-screen-loading
    x-data="{ loading: false }"
    x-show="loading"
    x-on:pageshow.window="loading = false"
    x-on:livewire:navigated.window="loading = false"
    x-on:click.window="
        const link = $event.target.closest('a[href]');
        if ($event.defaultPrevented || $event.button !== 0 || $event.ctrlKey || $event.metaKey || $event.shiftKey || $event.altKey || !link || link.hasAttribute('download') || (link.target &amp;&amp; link.target !== '_self')) return;
        const destination = new URL(link.href, window.location.href);
        if (destination.origin === window.location.origin &amp;&amp; (destination.pathname !== window.location.pathname || destination.search !== window.location.search) &amp;&amp; /^\/gestion\/(solicitudes-banco|codigos-radicacion|enlaces-banco|enlaces-seguimiento-banco)(\/|$)/.test(destination.pathname)) loading = true;
    "
    role="status"
    aria-live="polite"
    style="display: none"
>
    <span class="navigation-spinner" aria-hidden="true"></span>
    <span class="bank-table-loading-message">Cargando contenido…</span>
</div>

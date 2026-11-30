<div
    class="bank-table-loading"
    data-bank-table-loading
    wire:loading.delay.flex
    wire:target="gotoPage,nextPage,previousPage,setPage,tableRecordsPerPage,tableSearch,tableFilters,tableSort"
    role="status"
    aria-live="polite"
    aria-atomic="true"
    style="display: none"
>
    <span class="navigation-spinner" aria-hidden="true"></span>
    <span class="bank-table-loading-message">Cargando contenido…</span>
</div>

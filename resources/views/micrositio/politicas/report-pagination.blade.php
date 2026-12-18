<nav class="policy-report-pagination" aria-label="Páginas de indicadores" data-policy-report-pagination hidden>
    <button type="button" data-policy-report-previous>Anterior</button>
    <div class="policy-report-pages">
        @foreach (range(1, max(1, (int) ceil(count($api['indicators']) / 10))) as $pagina)
            <button type="button" data-policy-report-page="{{ $pagina }}" aria-label="Página {{ $pagina }} de indicadores" @if ($pagina === 1) aria-current="page" @endif>{{ $pagina }}</button>
        @endforeach
    </div>
    <button type="button" data-policy-report-next>Siguiente</button>
</nav>

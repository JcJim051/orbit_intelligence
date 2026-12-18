@php
    $fichaApi = $api['policy'];
@endphp
<section class="policy-api-section" aria-labelledby="policy-api-extra-heading">
    <h2 id="policy-api-extra-heading">Información complementaria</h2>
    <dl class="policy-metadata">
        <div><dt>Normativa asociada</dt><dd>{{ $fichaApi['associatedRegulation'] ?? 'No registrada' }}</dd></div>
        <div><dt>Comité</dt><dd>{{ filled($fichaApi['committee'] ?? null) && $fichaApi['committee'] !== 'N/A' ? $fichaApi['committee'] : 'No registrado' }}</dd></div>
        <div><dt>Entidad líder</dt><dd>{{ $fichaApi['leadEntity'] ?: 'No registrada' }}</dd></div>
        <div><dt>Población beneficiaria</dt><dd>@forelse ($fichaApi['beneficiaries'] ?? [] as $beneficiario){{ is_string($beneficiario) ? $beneficiario : ($beneficiario['name'] ?? 'Sin denominación') }}@if (!$loop->last), @endif @empty No registrada @endforelse</dd></div>
        <div><dt>ODS asociados</dt><dd>@forelse ($fichaApi['ods'] ?? [] as $ods){{ is_string($ods) ? $ods : ($ods['name'] ?? $ods['code'] ?? 'Sin denominación') }}@if (!$loop->last), @endif @empty No registrados @endforelse</dd></div>
    </dl>
</section>
@include('micrositio.politicas.marco-estrategico', ['api' => $api])

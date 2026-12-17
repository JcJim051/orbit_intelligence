@extends('layouts.public')
@section('title', 'Consultar solicitud de banco')
@section('content')
<div class="wrap bank-consult-page">
    <div class="bank-page-heading">
        <h1 id="status-title">Consulte su trámite</h1>
        <p>Elija cómo quiere consultar. Cada opción le permite encontrar la información que necesita.</p>
    </div>
    <section class="bank-status status-page" id="consultar-estado" aria-labelledby="status-title">
        @php
            $lookupMode = old('lookup_mode', request('modo', 'radicado'));
            $lookupMode = in_array($lookupMode, ['radicado', 'dependencia'], true) ? $lookupMode : 'radicado';
            $lookupOptions = [
                'radicado' => ['title' => 'Por radicado', 'description' => 'Abra el detalle de una solicitud.', 'label' => 'Número de radicado o seguimiento', 'placeholder' => 'Ej. BP-2026-ABC234', 'button' => 'Ver trámite', 'help' => 'Ingrese el número de seguimiento que recibió al enviar su solicitud.'],
                'dependencia' => ['title' => 'Por dependencia', 'description' => 'Vea todas sus solicitudes.', 'label' => 'Código de la dependencia', 'placeholder' => 'Ej. 3-SECRE-AMB', 'button' => 'Ver solicitudes', 'help' => 'Use el código entregado por Planeación. El listado aparece de la solicitud más reciente a la más antigua.'],
            ];
        @endphp
        <div class="bank-lookup-options" role="group" aria-label="Forma de consulta">
            @foreach ($lookupOptions as $mode => $option)
                <button type="button" class="bank-lookup-option" data-lookup-mode="{{ $mode }}" aria-pressed="{{ $lookupMode === $mode ? 'true' : 'false' }}" aria-controls="lookup-panel-{{ $mode }}">
                    <span><strong>{{ $option['title'] }}</strong><small>{{ $option['description'] }}</small></span>
                </button>
            @endforeach
        </div>
        @if ($errors->lookup->any())
            <div class="bank-errors" role="alert" id="lookup-errors" tabindex="-1"><button type="button" class="error-dismiss" data-dismiss-error aria-label="Cerrar mensaje de error"><span aria-hidden="true">×</span></button><ul>@foreach ($errors->lookup->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @if (session('bank_status_notice'))
            <div class="bank-success" role="status"><p>{{ session('bank_status_notice') }}</p></div>
        @endif
        @foreach ($lookupOptions as $mode => $option)
            <div id="lookup-panel-{{ $mode }}" class="bank-lookup-panel" data-lookup-panel="{{ $mode }}" @if ($lookupMode !== $mode) hidden @endif>
                <form class="lookup-form lookup-single" method="POST" action="{{ route('banks.status') }}">
                    @csrf
                    <input type="hidden" name="lookup_mode" value="{{ $mode }}">
                    <label for="lookup-{{ $mode }}">{{ $option['label'] }}
                        <input id="lookup-{{ $mode }}" name="lookup" type="text" placeholder="{{ $option['placeholder'] }}" value="{{ $lookupMode === $mode ? old('lookup') : '' }}" required maxlength="254" autocomplete="off" aria-describedby="lookup-help-{{ $mode }} @if($errors->lookup->has('lookup') && $lookupMode === $mode) lookup-errors @endif" @if($errors->lookup->has('lookup') && $lookupMode === $mode) aria-invalid="true" @endif>
                    </label>
                    <button class="request-button" type="submit">{{ $option['button'] }} <span aria-hidden="true">→</span></button>
                </form>
                <p id="lookup-help-{{ $mode }}" class="bank-lookup-hint">{{ $option['help'] }}</p>
            </div>
        @endforeach
        <noscript><p class="bank-lookup-fallback">Consultar: <a href="{{ route('banks.status.create', ['modo' => 'radicado']) }}">Por radicado</a> · <a href="{{ route('banks.status.create', ['modo' => 'dependencia']) }}">Por dependencia</a></p></noscript>
    </section>
    @if ($solicitudes)
        <div class="bank-results-heading"><h2>Solicitudes de {{ $dependencia->nombre }}</h2><span>{{ $solicitudes->total() }} {{ $solicitudes->total() === 1 ? 'solicitud encontrada' : 'solicitudes encontradas' }}</span></div>
        <div class="bank-dependency-results">
            @forelse ($solicitudes as $solicitud)
                <article class="bank-request-summary">
                    <div>
                        <h3>{{ $solicitud->numero_seguimiento }}</h3>
                        <p>{{ config('bank_requests.procedure_types.'.$solicitud->procedure_type, 'Trámite de banco') }}</p>
                        <p>Recibida: {{ $solicitud->created_at->timezone('America/Bogota')->format('d/m/Y, H:i') }} · Fecha de radicación: {{ $solicitud->fechaRadicacionEfectiva()?->format('d/m/Y') }}</p>
                    </div>
                    <span class="result-status result-status-{{ $solicitud->status->value }}">{{ $solicitud->status->label() }}</span>
                    <form method="POST" action="{{ route('banks.status') }}">
                        @csrf
                        <input type="hidden" name="lookup" value="{{ $solicitud->numero_seguimiento }}">
                        <button type="submit" class="bank-secondary-action" aria-label="Ver solicitud {{ $solicitud->numero_seguimiento }}">Ver <span aria-hidden="true">→</span></button>
                    </form>
                </article>
            @empty
                <p class="bank-empty-results" role="status">Esta dependencia aún no tiene solicitudes registradas.</p>
            @endforelse
        </div>
        @if ($solicitudes->hasPages())
            <nav class="bank-results-pagination" aria-label="Páginas de solicitudes">
                @if ($solicitudes->currentPage() > 1)
                    <form method="POST" action="{{ route('banks.status') }}">
                        @csrf
                        <input type="hidden" name="lookup_mode" value="dependencia">
                        <input type="hidden" name="lookup" value="{{ $dependencia->codigo_radicacion }}">
                        <input type="hidden" name="page" value="{{ $solicitudes->currentPage() - 1 }}">
                        <button type="submit" class="bank-secondary-action">Anterior</button>
                    </form>
                @endif
                <span>Página {{ $solicitudes->currentPage() }} de {{ $solicitudes->lastPage() }}</span>
                @if ($solicitudes->hasMorePages())
                    <form method="POST" action="{{ route('banks.status') }}">
                        @csrf
                        <input type="hidden" name="lookup_mode" value="dependencia">
                        <input type="hidden" name="lookup" value="{{ $dependencia->codigo_radicacion }}">
                        <input type="hidden" name="page" value="{{ $solicitudes->currentPage() + 1 }}">
                        <button type="submit" class="bank-secondary-action">Siguiente</button>
                    </form>
                @endif
            </nav>
        @endif
    @endif
    @if ($resultado)
        <div class="bank-results-heading"><h2>Resultados de la consulta</h2><span>1 solicitud encontrada</span></div>
        @php($result = $resultado)
        <section class="bank-result" aria-labelledby="result-reference" role="status">
            <header class="bank-result-header">
                <div>
                    <p class="result-label">Número de seguimiento</p>
                    <h2 id="result-reference" class="reference">{{ $result['reference'] }}</h2>
                    <p>{{ $result['secretariat'] }} · Recibido el {{ $result['received_at'] }} (hora de Colombia)</p>
                    <p><strong>Fecha de radicación:</strong> {{ $result['filing_date'] }}</p>
                </div>
                <span class="result-status result-status-{{ $result['status_value'] }}">{{ $result['status'] }}</span>
            </header>
            <div class="bank-result-body">
                <div>
                    <h3>Tipo de trámite</h3>
                    <p>{{ $result['procedure_type'] ?? 'No registrado' }}</p>
                    @if ($result['documents'])
                        @if ($result['budget_mode'])
                            <p>{{ $result['budget_mode'] }}</p>
                        @endif
                        @foreach ($result['documents'] as $document)
                            <h3>{{ $document->kind->label() }}</h3>
                            <p class="result-filename">{{ $document->original_filename }}</p>
                        @endforeach
                    @else
                    <h3>{{ $result['technical_opinion'] ? 'Carta de presentación' : 'Formato' }}</h3>
                    <p class="result-filename">{{ $result['filename'] }}</p>
                    <p>{{ $result['file_size'] }} MB</p>
                    @if ($result['annex_filename'])
                        <h3>{{ $result['technical_opinion'] ? 'Solicitud' : 'Anexo' }}</h3>
                        <p>{{ $result['annex_filename'] }}</p>
                    @endif
                    @endif
                    @if ($result['subject'])
                        <h3>Asunto</h3>
                        <p>{{ $result['subject'] }}</p>
                    @endif
                    @if ($result['observacion'])
                        <h3>Observación de Planeación</h3>
                        <p>{{ $result['observacion'] }}</p>
                    @endif
                </div>
                <div>
                    <h3>Seguimiento</h3>
                    <ol class="result-timeline">
                        @forelse ($result['historial'] as $paso)
                            <li>
                                <strong class="result-mark result-mark-{{ $paso['estado_valor'] }}">{{ $paso['estado'] }}</strong>
                                <span>{{ $paso['cuando'] }}</span>
                                @if ($paso['observacion'])<p>{{ $paso['observacion'] }}</p>@endif
                            </li>
                        @empty
                            <li><strong class="result-mark result-mark-{{ $result['status_value'] }}">{{ $result['status'] }}</strong><p>La solicitud quedó registrada.</p></li>
                        @endforelse
                    </ol>
                    <p><strong>Estado actual:</strong> {{ $result['status'] }}</p>
                </div>
            </div>
            @if ($result['puede_solicitar_anulacion'] || $result['puede_solicitar_correccion'])
            <div class="bank-revision-actions">
            @foreach (['anulacion' => 'Anulación de solicitud', 'correccion' => 'Corrección de Banco'] as $accion => $etiqueta)
                @if ($result['puede_solicitar_'.$accion])
                    <button class="request-button" type="button" data-open-bank-dialog="revision-{{ $accion }}" aria-haspopup="dialog">{{ $etiqueta }}</button>
                    <dialog class="bank-revision-dialog" id="revision-{{ $accion }}" aria-labelledby="titulo-{{ $accion }}" @if (session('bank_revision_accion') === $accion) data-reopen-bank-dialog @endif>
                        <h3 id="titulo-{{ $accion }}">{{ $etiqueta }}</h3>
                        <form method="POST" action="{{ route('banks.status.revision') }}">
                            @csrf
                            <input type="hidden" name="numero_seguimiento" value="{{ $result['reference'] }}">
                            <input type="hidden" name="accion" value="{{ $accion }}">
                            <div class="field">
                                <label for="motivo-{{ $accion }}">Descripción del motivo <span aria-hidden="true">*</span></label>
                                <textarea id="motivo-{{ $accion }}" name="motivo" rows="4" minlength="10" maxlength="2000" required autofocus>{{ old('accion') === $accion ? old('motivo') : '' }}</textarea>
                                @if (session('bank_revision_accion') === $accion)
                                    @error('motivo', 'revision')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                                @endif
                            </div>
                            <div class="bank-revision-buttons">
                                <button class="bank-secondary-action" type="button" data-close-bank-dialog>Cancelar</button>
                                <button class="request-button" type="submit">Enviar a Planeación</button>
                            </div>
                        </form>
                    </dialog>
                @endif
            @endforeach
            </div>
            @endif
            @if ($result['certificado_disponible'])
                <div class="bank-correction">
                    <h3>Certificado firmado</h3>
                    <a class="request-button" href="{{ route('banks.certificate.download', ['numero' => $result['reference']]) }}">Descargar certificado firmado</a>
                </div>
            @elseif ($result['certificado_suspendido'])
                <div class="bank-correction">
                    <h3>Certificado firmado</h3>
                    <p>La descarga está suspendida mientras se revisa la solicitud de anulación o corrección.</p>
                </div>
            @endif
            @if ($result['can_correct'])
                <form class="bank-correction" method="POST" action="{{ route('banks.correct') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="numero_seguimiento" value="{{ $result['reference'] }}">
                    <h3>Enviar la corrección</h3>
                    <p>El número de seguimiento se conserva. {{ $result['documents'] ? ($result['technical_opinion'] ? 'Cargue de nuevo los cuatro documentos en PDF.' : 'Cargue de nuevo los siete documentos en PDF.') : 'Cargue de nuevo el formato y, si aplica, el anexo.' }}</p>
                    @if ($errors->correction->any() || $errors->any())
                        <div class="bank-errors" role="alert"><ul>@foreach (array_merge($errors->correction->all(), $errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    <div class="bank-fields">
                        @if ($result['documents'])
                            @include('banks.project-documents', ['tramite' => $result['technical_opinion'] ? 'technical_opinion' : 'project_registration', 'visible' => true])
                        @else
                        <div class="field full">
                            <label for="bank_file">{{ $result['technical_opinion'] ? 'Carta de presentación' : 'Formato corregido' }} <span aria-hidden="true">*</span></label>
                            <div class="bank-upload bank-upload-area">
                                <input id="bank_file" name="bank_file" type="file" accept=".pdf,.doc,.docx" required aria-describedby="bank-file-help">
                                <p id="bank-file-help">PDF o Word (.doc, .docx). Máximo 10 MB.</p>
                            </div>
                        </div>
                        <div class="field full">
                            <label for="annex_file">{{ $result['technical_opinion'] ? 'Solicitud' : 'Anexo' }}</label>
                            <div class="bank-upload bank-upload-area">
                                <input id="annex_file" name="annex_file" type="file" accept=".pdf,.doc,.docx" aria-describedby="annex-file-help">
                                <p id="annex-file-help">Opcional. PDF o Word (.doc, .docx). Máximo 10 MB.</p>
                            </div>
                        </div>
                        @endif
                    </div>
                    <div class="bank-submit-row"><button type="submit" class="request-button">Enviar corrección <span aria-hidden="true">→</span></button></div>
                </form>
            @endif
        </section>
    @endif
</div>
@endsection

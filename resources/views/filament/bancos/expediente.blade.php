@php
    use App\Enums\BankRequestFileKind;
    use App\Enums\BankRequestStatus;

    $documentosProyecto = $solicitud->documentosProyecto();
    $formato = $solicitud->archivoActual(BankRequestFileKind::Formato);
    $anexo = $solicitud->archivoVigente(BankRequestFileKind::Anexo);
    $personas = $solicitud->archivoActual(BankRequestFileKind::PersonasCps);
    $vistoBueno = $solicitud->archivoActual(BankRequestFileKind::VistoBueno);
    $firmado = $solicitud->archivoVigente(BankRequestFileKind::Firmado);
    $versionVigente = $formato?->version ?? $anexo?->version ?? 1;
    $mostrarVersionesAnteriores = ! auth()->user()?->isInvestmentManager();
    if ($mostrarVersionesAnteriores) {
        $vigentes = collect([...$documentosProyecto, $formato, $anexo, $personas, $vistoBueno, $firmado])->filter()->pluck('id');
        $anteriores = $solicitud->files->whereNotIn('id', $vigentes)->sortBy('id')->groupBy('version');
    }
    $eventos = $solicitud->events->sortBy('id');
    $estado = $solicitud->status instanceof BankRequestStatus ? $solicitud->status : BankRequestStatus::Recibido;
@endphp

<div class="banco-revision">
    <header class="banco-revision-encabezado">
        <p>Expediente {{ $solicitud->numero_seguimiento }}</p>
        <h2>{{ $solicitud->subject }}</h2>
        <span class="banco-estado banco-estado-{{ $estado->value }}">{{ $estado->label() }}</span>
    </header>

    <dl class="banco-ficha">
        <div><dt>Tipo de trámite</dt><dd>{{ config('bank_requests.procedure_types')[$solicitud->procedure_type] ?? 'No registrado' }}</dd></div>
        @if ($solicitud->procedure_type === 'bank_certificate')
            @php $certificateOption = config('bank_requests.certificate_options')[$solicitud->contract_type] ?? null; @endphp
            <div><dt>Tipo de solicitud</dt><dd>{{ $certificateOption ?? match ($solicitud->contract_type) { 'cps' => 'CPS', 'other' => 'Otro', default => 'No registrado' } }}</dd></div>
            @if ($solicitud->contract_type !== 'process')
            @unless ($personas)
                <div><dt>{{ $certificateOption ? 'Cédula' : 'Referencia' }}</dt><dd>{{ $solicitud->contract_reference ?? 'No registrada' }}</dd></div>
            @endunless
            @endif
        @endif
        <div><dt>Dependencia</dt><dd>{{ $solicitud->dependencia?->nombre ?? 'Sin dependencia' }}</dd></div>
        <div><dt>Funcionario de la secretaría</dt><dd>{{ $solicitud->official_name }}</dd></div>
        <div><dt>Correo</dt><dd>{{ $solicitud->email }}</dd></div>
        <div><dt>Fecha de radicación</dt><dd>{{ $solicitud->fechaRadicacionEfectiva()?->format('d/m/Y') }}</dd></div>
        <div><dt>Recibida (hora de Colombia)</dt><dd>{{ $solicitud->created_at?->timezone(\App\Services\Bancos\HorarioRecepcionBanco::ZONA_HORARIA)->format('d/m/Y H:i') }}</dd></div>
    </dl>

    <section class="banco-paso" aria-labelledby="paso-documento">
        @if ($documentosProyecto)
            <h3 id="paso-documento">1. Documentos recibidos</h3>
            @if ($solicitud->budget_mode)
                <p>{{ config('bank_requests.budget_modes')[$solicitud->budget_mode] }}</p>
            @endif
            <ul>
                @foreach ($documentosProyecto as $archivo)
                    <li>
                        <span>{{ $archivo->kind->label() }} · versión {{ $archivo->version }}</span>
                        @include('filament.bancos.archivo-acciones', ['archivo' => $archivo])
                    </li>
                @endforeach
            </ul>
        @else
        <h3 id="paso-documento">1. Documento recibido</h3>
        <p>Revise el formato vigente de la secretaría asignada. Si ya hubo una corrección, esta es la última versión.</p>
        <ul>
            @if ($formato)
                <li>
                    <span>{{ $solicitud->procedure_type === 'technical_opinion' ? 'Carta de presentación' : 'Formato' }} · versión {{ $formato->version }}</span>
                    @include('filament.bancos.archivo-acciones', ['archivo' => $formato])
                </li>
            @endif
            @if ($personas)
                <li>
                    <span>Plantilla de personas CPS</span>
                    @include('filament.bancos.archivo-acciones', ['archivo' => $personas])
                </li>
            @endif
            <li>
                <span>{{ $solicitud->procedure_type === 'technical_opinion' ? 'Solicitud' : 'Anexo' }} · versión {{ $anexo->version ?? $versionVigente }}</span>
                @if ($anexo)
                    @include('filament.bancos.archivo-acciones', ['archivo' => $anexo])
                @else
                    <em>Sin anexo</em>
                @endif
            </li>
        </ul>
        @endif
    </section>

    @if ($estado->permiteDecisionInicial())
        @can('update', $solicitud)
        <section class="banco-paso" aria-labelledby="paso-decision">
            <h3 id="paso-decision">2. Decisión</h3>
            <p>Elija el estado. Si lo devuelve, escriba por qué: la secretaría ve ese motivo, corrige el archivo y lo reenvía con este mismo número.</p>
            <div class="banco-decisiones">
                <button type="button" class="es-proceso" wire:click="mountAction('enProceso')">En proceso</button>
                <button type="button" class="es-aceptar" wire:click="mountAction('aceptar')">Aceptar</button>
                <button type="button" class="es-devolver" wire:click="mountAction('devolver')">Devolver</button>
            </div>
        </section>
        @endcan
    @else
        <section class="banco-paso" aria-labelledby="paso-firma">
            <h3 id="paso-firma">2. Visto bueno, firma y radicación</h3>
            @switch($estado)
                @case(BankRequestStatus::Aceptado)
                    <p>Expida el certificado en Geryco y adjúntelo aquí para enviarlo a Gerencia.</p>
                    @break
                @case(BankRequestStatus::EnFirma)
                    <p>Gerencia debe comparar el documento con {{ $documentosProyecto ? ($solicitud->procedure_type === 'technical_opinion' ? 'los cuatro documentos recibidos' : 'los siete documentos recibidos') : 'el formato y el anexo recibidos' }}, descargarlo, firmarlo y cargar la versión firmada.</p>
                    @break
                @case(BankRequestStatus::Firmado)
                    <p>El certificado firmado está guardado y listo para enviar a la secretaría.</p>
                    @break
                @case(BankRequestStatus::Radicado)
                    <p>El certificado está disponible en la consulta pública usando el número de seguimiento.</p>
                    @break
                @case(BankRequestStatus::AnulacionSolicitada)
                    <p>El enlace solicitó anular el trámite. Planeación puede revisar el motivo en el historial.</p>
                    @break
                @case(BankRequestStatus::CorreccionSolicitada)
                    <p>Revise el motivo en el historial antes de iniciar la corrección.</p>
                    @break
                @case(BankRequestStatus::EnCorreccion)
                    <p>Adjunte el documento corregido y envíelo nuevamente a Gerencia.</p>
                    @break
            @endswitch
            @if ($vistoBueno || $firmado)
                <ul>
                    @foreach (array_filter([$vistoBueno, $firmado]) as $documento)
                        <li>
                            <span>{{ $documento->kind->label() }}</span>
                            @include('filament.bancos.archivo-acciones', ['archivo' => $documento])
                        </li>
                    @endforeach
                </ul>
            @endif
            @can('enviarAFirma', $solicitud)
                @if ($estado === BankRequestStatus::CorreccionSolicitada)
                    <div class="banco-decisiones"><button type="button" class="es-proceso" wire:click="mountAction('iniciarCorreccion')">Poner corrección en proceso</button></div>
                @elseif ($estado->permiteEnviarAFirma())
                    <div class="banco-decisiones">
                        <button type="button" class="es-aceptar" wire:click="mountAction('enviarAFirma')">Dar visto bueno y enviar a firma</button>
                        @if ($estado === BankRequestStatus::Aceptado)
                            <div class="banco-enlaces-externos">
                                <a href="https://geryco.meta.gov.co/geryco/index.php" target="_blank" rel="noopener noreferrer">Ir a Geryco</a>
                                <a href="https://firmasegura.meta.gov.co/" target="_blank" rel="noopener noreferrer">Ir a FirmaSegura</a>
                            </div>
                        @endif
                    </div>
                @endif
            @endcan
            @can('gestionarFirma', $solicitud)
                @if ($estado === BankRequestStatus::EnFirma)
                    <div class="banco-decisiones">
                        <button type="button" class="es-aceptar" wire:click="mountAction('cargarFirmado')">Cargar certificado firmado</button>
                        <div class="banco-enlaces-externos">
                            <a href="https://firmasegura.meta.gov.co/" target="_blank" rel="noopener noreferrer">Ir a FirmaSegura</a>
                        </div>
                    </div>
                @elseif ($estado === BankRequestStatus::Firmado)
                    <div class="banco-decisiones"><button type="button" class="es-aceptar" wire:click="mountAction('cargarFirmado')">Enviar certificado guardado</button></div>
                @elseif ($estado === BankRequestStatus::Radicado)
                    <div class="banco-decisiones"><button type="button" class="es-aceptar" wire:click="mountAction('cargarFirmado')">Reemplazar y reenviar firmado</button></div>
                @endif
                @if (in_array($estado, [BankRequestStatus::EnFirma, BankRequestStatus::Firmado], true))
                    <div class="banco-decisiones"><button type="button" class="es-devolver" wire:click="mountAction('solicitarCorreccion')">Solicitar corrección</button></div>
                @endif
            @endcan
        </section>
    @endif

    <section class="banco-paso" aria-labelledby="paso-traza">
        <h3 id="paso-traza">3. Trazabilidad</h3>
        <p>Cada cambio de estado y cada reenvío queda en este expediente.</p>

        @if ($mostrarVersionesAnteriores)
        <h4>Versiones anteriores</h4>
        @if ($anteriores->isEmpty())
            <p class="banco-vacio">Todavía no hay correcciones. Si devuelve el formato, la nueva carga aparecerá aquí.</p>
        @else
            @foreach ($anteriores as $version => $archivos)
                <p class="banco-version">Versión {{ $version }}</p>
                <ul>
                    @foreach ($archivos as $archivo)
                        <li>
                            <span>{{ $archivo->kind->label() }}</span>
                            @include('filament.bancos.archivo-acciones', ['archivo' => $archivo])
                        </li>
                    @endforeach
                </ul>
            @endforeach
        @endif
        @endif

        <h4>Historial</h4>
        <ol class="banco-historial">
            @foreach ($eventos as $evento)
                <li>
                    <strong class="banco-estado banco-estado-{{ $evento->to_status->value }}">{{ $evento->to_status->label() }}</strong>
                    <time datetime="{{ $evento->created_at?->toIso8601String() }}">{{ $evento->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</time>
                    @if ($evento->user)
                        <span>{{ $evento->user->name }}</span>
                    @endif
                    @if ($evento->observation)
                        <blockquote>{{ $evento->observation }}</blockquote>
                    @endif
                </li>
            @endforeach
        </ol>
    </section>
</div>

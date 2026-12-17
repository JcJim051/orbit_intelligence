@extends('layouts.public')

@section('title', 'Solicitud de banco')

@section('content')
<section class="bank-intro bank-request-page wrap {{ ! $recepcion['abierta'] ? 'bank-reception-closed' : '' }}" aria-labelledby="request-title">
    <div class="bank-page-heading">
        <h1 id="request-title" class="{{ $recepcion['abierta'] ? 'visually-hidden' : '' }}">{{ $recepcion['abierta'] ? 'Solicitar banco' : 'Solicitudes de banco' }}</h1>
        <p>{{ $recepcion['abierta'] ? 'Identifique la dependencia con su código y adjunte el formato del banco de proyectos.' : 'Consulte el horario de recepción o revise el estado de sus trámites.' }}</p>
    </div>
    <div class="bank-layout">
        @if ($recepcion['abierta'])
        <aside class="bank-guidance" aria-labelledby="bank-guidance-title">
            <h2 id="bank-guidance-title">Antes de comenzar</h2>
            <ol class="bank-steps">
                <li><strong>Escriba el código</strong><span>Planeación se lo entrega a la secretaría. El sistema muestra la dependencia para que la confirme.</span></li>
                <li id="standard-file-guide"><strong>Adjunte el formato</strong><span>PDF o Word, con un tamaño máximo de 10 MB. El anexo es opcional.</span></li>
                <li id="project-file-guide" hidden><strong>Adjunte los siete documentos</strong><span>Un PDF por campo, de máximo 10 MB cada uno.</span></li>
                <li><strong>Conserve su número</strong><span>Lo verá al enviar y también llegará al correo que escriba.</span></li>
            </ol>
            <div class="bank-guidance-consult"><p>¿Ya envió una solicitud?</p><a class="bank-secondary-action" href="{{ route('banks.status.create') }}">Consultar estado</a></div>
        </aside>
        @endif
        <div>
            @if (session('bank_request_reference'))
                <div class="bank-success" role="status">
                    <h2>Solicitud recibida</h2>
                    <p>Su información y el formato del banco se guardaron correctamente. También enviamos el número al correo que escribió.</p>
                    @if (session('bank_filing_date'))<p><strong>Fecha de radicación:</strong> {{ session('bank_filing_date') }}</p>@endif
                    <p><strong>Número de seguimiento:</strong><br><span class="reference">{{ session('bank_request_reference') }}</span></p>
                    <p><a href="{{ route('banks.status.create') }}">Consultar el estado de esta solicitud</a></p>
                </div>
            @endif
            <section class="bank-form-panel" aria-labelledby="bank-data-title">
                @if ($recepcion['abierta'])
                <div class="bank-card-heading"><h2 id="bank-data-title">Datos de la solicitud</h2><p>Los campos con <span aria-hidden="true">*</span> son obligatorios.</p></div>
                @endif
                <div class="bank-form-content">
                    @if ($errors->any())
                        <div class="bank-errors" role="alert" tabindex="-1"><button type="button" class="error-dismiss" data-dismiss-error aria-label="Cerrar mensaje de error"><span aria-hidden="true">×</span></button>
                            <strong>Revise los siguientes campos:</strong>
                            <ul>@foreach ($errors->messages() as $field => $messages)<li><a href="#{{ $field }}">{{ $messages[0] }}</a></li>@endforeach</ul>
                        </div>
                    @endif

                    @if (! $recepcion['abierta'])
                        <div id="horario" class="bank-hours-notice" role="status" tabindex="-1">
                            <div class="bank-hours-heading"><h2 id="bank-data-title">Fuera del horario de recepción</h2><span class="bank-hours-badge">Recepción pausada</span></div>
                            <p>Por ahora no recibimos nuevas solicitudes. Podrá enviar su trámite cuando se reanude la atención.</p>
                            <dl class="bank-hours-schedule">
                                <div><dt>Horario de atención</dt><dd>{{ $recepcion['descripcion'] }}</dd></div>
                                <div class="bank-next-opening"><dt>Próxima apertura</dt><dd>{{ $recepcion['proxima_apertura'] }}</dd></div>
                            </dl>
                            <div class="bank-hours-actions"><p>La consulta de trámites sigue disponible.</p><a class="request-button" href="{{ route('banks.status.create') }}">Consultar estado <span aria-hidden="true">→</span></a></div>
                        </div>
                    @else
                    @unless ($dependencia)
                        <form method="POST" action="{{ route('banks.identify') }}" novalidate>
                            @csrf
                            <div class="bank-fields">
                                <div class="field full">
                                    <label for="codigo">Código de la dependencia <span aria-hidden="true">*</span></label>
                                    <input id="codigo" name="codigo" type="text" value="{{ old('codigo') }}" maxlength="20" autocomplete="off" required @error('codigo') aria-invalid="true" aria-describedby="codigo-error" @enderror>
                                    @error('codigo')<p class="field-error" id="codigo-error">{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <div class="bank-submit-row"><span class="bank-submit-note">El código identifica la secretaría. No lo publique.</span><button type="submit" class="request-button">Continuar</button></div>
                        </form>
                    @else
                        <div class="bank-dependency" role="status">
                            <div class="bank-dependency-info">
                                <span class="bank-dependency-label">Dependencia identificada</span>
                                <strong>{{ $dependencia->nombre }}</strong>
                            </div>
                            <a class="bank-secondary-action" href="{{ route('banks.create', ['cambiar' => 1]) }}">Cambiar código</a>
                        </div>
                        <form method="POST" action="{{ route('banks.store') }}" enctype="multipart/form-data" novalidate>
                            @csrf
                            <input type="hidden" name="codigo" value="{{ $codigo }}">
                            @php
                                $bpinProcedureTypes = config('bank_requests.bpin_procedure_types');
                                $requiresBpin = in_array(old('procedure_type'), $bpinProcedureTypes, true);
                                $isBankCertificate = old('procedure_type') === 'bank_certificate';
                                $certificateOptions = config('bank_requests.certificate_options');
                                $massOptions = config('bank_requests.mass_certificate_options');
                                $requiresMassFile = $isBankCertificate && in_array(old('contract_type'), $massOptions, true);
                                $copPattern = config('bank_requests.cop_pattern');
                                $requiresCedula = $isBankCertificate && in_array(old('contract_type'), ['cps_new', 'cps_add'], true);
                                $hasCertificateOption = $isBankCertificate && in_array(old('contract_type'), array_keys($certificateOptions), true);
                            @endphp
                            <div class="bank-fields">
                                <div class="field full">
                                    <label for="procedure_type">Tipo de trámite <span aria-hidden="true">*</span></label>
                                    <select id="procedure_type" name="procedure_type" required aria-describedby="procedure-type-help @error('procedure_type') procedure_type-error @enderror" @error('procedure_type') aria-invalid="true" @enderror>
                                        <option value="">Seleccione el tipo de trámite</option>
                                        @foreach ($procedureTypes as $code => $label)
                                            <option value="{{ $code }}"@if(in_array($code, $bpinProcedureTypes, true)) data-requires-bpin @endif @selected(old('procedure_type') === $code)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <p id="procedure-type-help" class="bank-procedure-help">{{ $procedureTypes[old('procedure_type')] ?? 'Seleccione el servicio que necesita solicitar.' }}</p>
                                    @error('procedure_type')<p class="field-error" id="procedure_type-error">{{ $message }}</p>@enderror
                                </div>
                                @php
                                    $isProject = old('procedure_type') === 'project_registration';
                                    $isBudgetCertificate = old('procedure_type') === 'budget_certificate';
                                    $isTechnicalOpinion = old('procedure_type') === 'technical_opinion';
                                    $usesDocumentList = $isProject || $isBudgetCertificate || $isTechnicalOpinion;
                                @endphp
                                <div class="field full" id="budget-modes" role="radiogroup" aria-label="Modalidad presupuestal" @if (!$isProject) hidden @endif>
                                    @foreach (config('bank_requests.budget_modes') as $mode => $label)
                                        <label>
                                            <input type="radio" name="budget_mode" value="{{ $mode }}" @checked(old('budget_mode') === $mode) required @disabled(!$isProject)>
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                    @error('budget_mode')<p class="field-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="field" id="contract-type-field" @if (!$isBankCertificate) hidden @endif>
                                    <label for="contract_type">Tipo de solicitud <span aria-hidden="true">*</span></label>
                                    <select id="contract_type" name="contract_type" @required($isBankCertificate) @disabled(!$isBankCertificate) @error('contract_type') aria-invalid="true" aria-describedby="contract_type-error" @enderror>
                                        <option value="">Seleccione una opción</option>
                                        @foreach ($certificateOptions as $code => $label)
                                            <option value="{{ $code }}" @if(in_array($code, $massOptions, true)) data-requires-mass-file @endif @selected(old('contract_type') === $code)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('contract_type')<p class="field-error" id="contract_type-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="field" id="contract-reference-field" @if (!$requiresCedula) hidden @endif>
                                    <label for="contract_reference">Cédula <span aria-hidden="true">*</span></label>
                                    <input id="contract_reference" name="contract_reference" type="text" value="{{ old('contract_reference') }}" maxlength="150" inputmode="numeric" pattern="[0-9]+" @required($requiresCedula) @disabled(!$requiresCedula) @error('contract_reference') aria-describedby="contract_reference-error" aria-invalid="true" @enderror>
                                    @error('contract_reference')<p class="field-error" id="contract_reference-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="field full" id="mass-file-field" @if (!$requiresMassFile) hidden @endif>
                                    <label for="mass_file">Plantilla de Excel para ingresar cédulas <span aria-hidden="true">*</span></label>
                                    <p><a class="bank-secondary-action" href="{{ route('banks.mass.template') }}">Descargar plantilla Excel</a></p>
                                    <div class="bank-upload bank-upload-area">
                                        <input id="mass_file" name="mass_file" type="file" accept=".xlsx" data-review-url="{{ route('banks.mass.review') }}" @required($requiresMassFile) @disabled(!$requiresMassFile) aria-describedby="mass-file-help mass-file-result @error('mass_file') mass-file-error @enderror" @error('mass_file') aria-invalid="true" @enderror>
                                        <p id="mass-file-help">Diligencie Cédula y Nombre, una persona por fila. Archivo .xlsx de hasta 2 MB.</p>
                                    </div>
                                    <p id="mass-file-result" role="status" hidden></p>
                                    @error('mass_file')<p class="field-error" id="mass-file-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="field" id="subject-field" @if ($isBankCertificate && !$hasCertificateOption) hidden @endif>
                                    <label for="subject"><span id="subject-label">{{ $isBankCertificate ? 'Valor' : ($requiresBpin ? 'BPIN' : 'Asunto') }}</span> <span aria-hidden="true">*</span></label>
                                    <input id="subject" name="subject" type="text" value="{{ old('subject') }}" maxlength="200" data-cop-pattern="{{ $copPattern }}" @if($isBankCertificate) inputmode="decimal" pattern="{{ $copPattern }}" @elseif($requiresBpin) inputmode="numeric" pattern="[0-9]+" @endif @required(!$isBankCertificate || $hasCertificateOption) @disabled($isBankCertificate && !$hasCertificateOption) aria-describedby="value-help @error('subject') subject-error @enderror" @error('subject') aria-invalid="true" @enderror>
                                    <p id="value-help" @if (!$isBankCertificate || !$hasCertificateOption) hidden @endif>Pesos colombianos.</p>
                                    @error('subject')<p class="field-error" id="subject-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="field">
                                    <label for="official_name">Nombre del enlace <span aria-hidden="true">*</span></label>
                                    <input id="official_name" name="official_name" type="text" value="{{ old('official_name') }}" maxlength="150" autocomplete="name" required @error('official_name') aria-invalid="true" aria-describedby="official_name-error" @enderror>
                                    @error('official_name')<p class="field-error" id="official_name-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="field full">
                                    <label for="email">Correo del enlace <span aria-hidden="true">*</span></label>
                                    <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="254" autocomplete="email" required aria-describedby="email-help @error('email') email-error @enderror" @error('email') aria-invalid="true" @enderror>
                                    <p id="email-help">Aquí recibirás las notificaciones de la solicitud y el número de seguimiento.</p>
                                    @error('email')<p class="field-error" id="email-error">{{ $message }}</p>@enderror
                                </div>
                                @include('banks.project-documents', ['tramite' => 'project_registration', 'visible' => $isBudgetCertificate || ($isProject && old('budget_mode'))])
                                @include('banks.project-documents', ['tramite' => 'technical_opinion', 'visible' => $isTechnicalOpinion])
                                <div class="field full" data-standard-document @if ($usesDocumentList) hidden @endif>
                                    <label for="bank_file">Formato <span aria-hidden="true">*</span></label>
                                    <div class="bank-upload bank-upload-area">
                                        <input id="bank_file" name="bank_file" type="file" @disabled($usesDocumentList) accept=".pdf,.doc,.docx" required aria-describedby="bank-file-help @error('bank_file') bank_file-error @enderror" @error('bank_file') aria-invalid="true" @enderror>
                                        <p id="bank-file-help">PDF o Word (.doc, .docx). Máximo 10 MB.</p>
                                    </div>
                                    <p id="bank-preview-message" class="file-preview-message" role="status" hidden></p>
                                    <details class="pdf-preview" id="bank-pdf-preview" open hidden>
                                        <summary>Vista previa del PDF</summary>
                                        <iframe title="Vista previa del documento seleccionado" id="bank-pdf-frame"></iframe>
                                        <a id="bank-pdf-link" target="_blank" rel="noopener">Abrir PDF en otra pestaña</a>
                                    </details>
                                    @error('bank_file')<p class="field-error" id="bank_file-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="field full" data-standard-document @if ($usesDocumentList) hidden @endif>
                                    <label for="annex_file">Anexo</label>
                                    <div class="bank-upload bank-upload-area">
                                        <input id="annex_file" name="annex_file" type="file" @disabled($usesDocumentList) accept=".pdf,.doc,.docx" aria-describedby="annex-file-help @error('annex_file') annex_file-error @enderror" @error('annex_file') aria-invalid="true" @enderror>
                                        <p id="annex-file-help">Opcional. PDF o Word (.doc, .docx). Máximo 10 MB.</p>
                                    </div>
                                    @error('annex_file')<p class="field-error" id="annex_file-error">{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <div class="bank-submit-row"><span class="bank-submit-note">Revise la información antes de enviar.</span><button type="submit" class="request-button">Solicitar</button></div>
                        </form>
                    @endunless
                    @endif
                </div>
            </section>
        </div>
    </div>
</section>
@endsection

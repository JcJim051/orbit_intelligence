const contrastButton = document.querySelector('[data-accessibility="contrast"]');
document.querySelectorAll('[data-open-bank-dialog]').forEach((button) => {
    const dialog = document.getElementById(button.dataset.openBankDialog);
    button.addEventListener('click', () => dialog.showModal());
    dialog.querySelector('[data-close-bank-dialog]').addEventListener('click', () => dialog.close());
});
document.querySelector('[data-reopen-bank-dialog]')?.showModal();
const decreaseButton = document.querySelector('[data-accessibility="decrease"]');
const increaseButton = document.querySelector('[data-accessibility="increase"]');
let contrast = false;
let fontSize = 16;

try {
    contrast = localStorage.getItem('bank-contrast') === 'true';
    fontSize = Math.max(14, Math.min(32, Number(localStorage.getItem('bank-font-size')) || 16));
} catch {
    // Preferences remain usable when the browser blocks local storage.
}

function applyPreferences() {
    document.body.classList.toggle('hc', contrast);
    document.documentElement.style.fontSize = `${fontSize}px`;
    contrastButton?.setAttribute('aria-pressed', String(contrast));
    if (decreaseButton) decreaseButton.disabled = fontSize <= 14;
    if (increaseButton) increaseButton.disabled = fontSize >= 32;
    try {
        localStorage.setItem('bank-contrast', String(contrast));
        localStorage.setItem('bank-font-size', String(fontSize));
    } catch {
        // Use the selected settings for this page even if they cannot be saved.
    }
}

contrastButton?.addEventListener('click', () => {
    contrast = !contrast;
    applyPreferences();
});
decreaseButton?.addEventListener('click', () => {
    fontSize = Math.max(14, fontSize - 2);
    applyPreferences();
});
increaseButton?.addEventListener('click', () => {
    fontSize = Math.min(32, fontSize + 2);
    applyPreferences();
});
applyPreferences();

const backToTop = document.querySelector('.back-to-top');
function updateBackToTop() {
    if (backToTop) backToTop.hidden = document.documentElement.scrollHeight < innerHeight * 2 || scrollY < innerHeight;
}
backToTop?.addEventListener('click', () => {
    window.scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
    document.querySelector('.top')?.focus({ preventScroll: true });
});
addEventListener('scroll', updateBackToTop, { passive: true });
addEventListener('resize', updateBackToTop);
updateBackToTop();


// Preview the local selection without uploading it or retaining its blob URL.
const bankFile = document.querySelector('#bank_file');
const pdfPreview = document.querySelector('#bank-pdf-preview');
const pdfFrame = document.querySelector('#bank-pdf-frame');
const pdfLink = document.querySelector('#bank-pdf-link');
const previewMessage = document.querySelector('#bank-preview-message');
let previewUrl;

function clearPdfPreview() {
    if (pdfPreview) pdfPreview.hidden = true;
    pdfFrame?.removeAttribute('src');
    pdfLink?.removeAttribute('href');
    if (previewMessage) previewMessage.hidden = true;
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = undefined;
}

bankFile?.addEventListener('change', () => {
    clearPdfPreview();
    const file = bankFile.files?.[0];
    if (!file || !pdfPreview || !pdfFrame || !pdfLink || !previewMessage) return;
    if (file.size > 10 * 1024 * 1024) {
        previewMessage.textContent = 'El archivo supera los 10 MB. Seleccione un archivo más pequeño.';
        previewMessage.hidden = false;
        return;
    }
    if (!/\.pdf$/i.test(file.name) || (file.type && file.type !== 'application/pdf')) {
        previewMessage.textContent = 'La vista previa está disponible para PDF. El documento de Word se adjuntará al enviar la solicitud.';
        previewMessage.hidden = false;
        return;
    }
    previewUrl = URL.createObjectURL(file);
    pdfFrame.src = previewUrl;
    pdfLink.href = previewUrl;
    pdfPreview.hidden = false;
    pdfPreview.open = true;
    previewMessage.textContent = `PDF seleccionado: ${file.name}. Aún no se ha enviado.`;
    previewMessage.hidden = false;
});
bankFile?.form?.addEventListener('reset', clearPdfPreview);
addEventListener('pagehide', clearPdfPreview);


document.querySelectorAll('[data-dismiss-error]').forEach((button) => {
    button.addEventListener('click', () => {
        const alert = button.closest('.bank-errors');
        if (!alert) return;
        alert.hidden = true;
        document.querySelector('[aria-invalid="true"]')?.focus({ preventScroll: true });
    });
});


const procedureType = document.querySelector('#procedure_type');
const procedureTypeHelp = document.querySelector('#procedure-type-help');
const subject = document.querySelector('#subject');
const subjectLabel = document.querySelector('#subject-label');
const subjectField = document.querySelector('#subject-field');
const contractType = document.querySelector('#contract_type');
const contractTypeField = document.querySelector('#contract-type-field');
const contractReference = document.querySelector('#contract_reference');
const contractReferenceField = document.querySelector('#contract-reference-field');
const massFile = document.querySelector('#mass_file');
const massFileField = document.querySelector('#mass-file-field');
const massFileResult = document.querySelector('#mass-file-result');
const valueHelp = document.querySelector('#value-help');
const copPattern = subject ? new RegExp(`^${subject.dataset.copPattern}$`) : null;
let massReview;

function selectedProcedureRequiresBpin() {
    return procedureType?.selectedOptions[0]?.hasAttribute('data-requires-bpin') ?? false;
}

function updateProcedureFields() {
    if (!procedureType) return;

    const isProject = procedureType.value === 'project_registration';
    const modes = document.querySelector('#budget-modes');
    modes.hidden = !isProject;
    modes.querySelectorAll('input').forEach((input) => { input.disabled = !isProject; });
    const isBudgetCertificate = procedureType.value === 'budget_certificate';
    const isTechnicalOpinion = procedureType.value === 'technical_opinion';
    const usesProjectDocuments = isProject || isBudgetCertificate || isTechnicalOpinion;
    const showDocuments = isBudgetCertificate || isTechnicalOpinion || (isProject && Boolean(modes.querySelector(':checked')));
    const documentGroup = isTechnicalOpinion ? 'technical_opinion' : 'project_registration';
    document.querySelector('#project-file-guide strong').textContent = isTechnicalOpinion
        ? 'Adjunte los cuatro documentos' : 'Adjunte los siete documentos';
    document.querySelectorAll('[data-standard-document], [data-project-document]').forEach((field) => {
        field.hidden = field.hasAttribute('data-project-document')
            ? !showDocuments || field.dataset.projectDocument !== documentGroup
            : usesProjectDocuments;
        field.querySelector('input').disabled = field.hidden;
    });
    document.querySelector('#standard-file-guide').hidden = usesProjectDocuments;
    document.querySelector('#project-file-guide').hidden = !usesProjectDocuments;

    const isBankCertificate = procedureType.value === 'bank_certificate';
    const hasCertificateOption = isBankCertificate && contractType.value !== '';
    const requiresBpin = selectedProcedureRequiresBpin();
    contractTypeField.hidden = !isBankCertificate;
    contractType.disabled = !isBankCertificate;
    contractType.required = isBankCertificate;
    const requiresCedula = isBankCertificate && ['cps_new', 'cps_add'].includes(contractType.value);
    contractReferenceField.hidden = !requiresCedula;
    contractReference.disabled = !requiresCedula;
    contractReference.required = requiresCedula;
    const requiresMassFile = isBankCertificate && contractType.selectedOptions[0]?.hasAttribute('data-requires-mass-file');
    massFileField.hidden = !requiresMassFile;
    massFile.disabled = !requiresMassFile;
    massFile.required = Boolean(requiresMassFile);
    subjectField.hidden = isBankCertificate && !hasCertificateOption;
    subject.disabled = subjectField.hidden;
    subject.required = !subjectField.hidden;
    subjectLabel.textContent = isBankCertificate ? 'Valor' : (requiresBpin ? 'BPIN' : 'Asunto');
    valueHelp.hidden = !hasCertificateOption;
    if (isBankCertificate) {
        subject.setAttribute('inputmode', 'decimal');
        subject.setAttribute('pattern', subject.dataset.copPattern);
    } else if (requiresBpin) {
        subject.setAttribute('inputmode', 'numeric');
        subject.setAttribute('pattern', '[0-9]+');
    } else {
        subject.removeAttribute('inputmode');
        subject.removeAttribute('pattern');
    }
}

document.querySelector('#budget-modes')?.addEventListener('change', updateProcedureFields);
procedureType?.addEventListener('change', updateProcedureFields);
contractType?.addEventListener('change', updateProcedureFields);
procedureType?.form?.addEventListener('reset', () => { queueMicrotask(updateProcedureFields); });
subject?.addEventListener('input', () => {
    if (subject.inputMode === 'numeric') {
        subject.value = subject.value.replace(/[^0-9]/g, '');
    }
});
subject?.addEventListener('blur', () => {
    if (subject.inputMode !== 'decimal' || !copPattern.test(subject.value)) return;

    const [enteros, centavos] = subject.value.replaceAll('.', '').split(',');
    const agrupado = enteros.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    subject.value = centavos === undefined ? agrupado : `${agrupado},${centavos}`;
});
contractReference?.addEventListener('input', () => {
    contractReference.value = contractReference.value.replace(/[^0-9]/g, '');
});
massFile?.addEventListener('change', async () => {
    massReview?.abort();
    const archivo = massFile.files[0];
    massFileResult.hidden = !archivo;
    if (!archivo) return;

    const revision = new AbortController();
    massReview = revision;
    massFileResult.textContent = 'Validando plantilla…';
    const datos = new FormData();
    datos.set('codigo', massFile.form.elements.codigo.value);
    datos.set('_token', massFile.form.elements._token.value);
    datos.set('mass_file', archivo);
    try {
        const respuesta = await fetch(massFile.dataset.reviewUrl, {
            method: 'POST',
            body: datos,
            headers: { Accept: 'application/json' },
            signal: revision.signal,
        });
        const resultado = await respuesta.json();
        if (revision.signal.aborted) return;

        const errores = resultado.errores ?? resultado.errors?.mass_file ?? [];
        const mensajes = respuesta.ok ? [`Personas válidas en la plantilla: ${resultado.personas}.`, ...errores] : errores;
        massFileResult.textContent = mensajes.join(' ') || 'No se pudo validar la plantilla. Verifique que sea un archivo .xlsx de hasta 2 MB.';
    } catch {
        if (!revision.signal.aborted) massFileResult.textContent = 'No se pudo validar la plantilla. Intente de nuevo.';
    }
});
updateProcedureFields();

procedureType?.addEventListener('change', () => {
    if (procedureTypeHelp) procedureTypeHelp.textContent = procedureType.value
        ? procedureType.selectedOptions[0].textContent.trim()
        : 'Seleccione el servicio que necesita solicitar.';
});

// Keep consultation methods separate without reloading the page.
document.querySelectorAll('[data-lookup-mode]').forEach((button) => {
    button.addEventListener('click', () => {
        const mode = button.dataset.lookupMode;
        document.querySelectorAll('[data-lookup-mode]').forEach((option) => {
            option.setAttribute('aria-pressed', String(option === button));
        });
        document.querySelectorAll('[data-lookup-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.lookupPanel !== mode;
        });
        document.querySelector('#lookup-errors')?.remove();
        document.querySelector(`#lookup-panel-${mode} input[name="lookup"]`)?.focus();
    });
});

export class PdfSourceError extends Error {}

export async function obtenerDocumentoPdf(url, { signal } = {}) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/pdf' },
        signal,
    });
    if (response.status === 401 || response.status === 403 ||
        (response.redirected && /\/login(?:[/?#]|$)/.test(response.url))) {
        throw new PdfSourceError('La sesión terminó o no tiene permiso para ver este documento. Ingrese nuevamente e intente abrirlo.');
    }
    if (response.status === 404) {
        throw new PdfSourceError('El documento ya no está disponible. Actualice las solicitudes e intente nuevamente.');
    }
    if (!response.ok) {
        throw new PdfSourceError('El servidor no pudo entregar el PDF para la vista previa. Intente nuevamente o use Descargar.');
    }
    const data = new Uint8Array(await response.arrayBuffer());
    if (String.fromCharCode(...data.subarray(0, 5)) !== '%PDF-') {
        throw new PdfSourceError('La respuesta recibida no es un PDF. Ingrese nuevamente al sistema o use Descargar.');
    }
    return data;
}

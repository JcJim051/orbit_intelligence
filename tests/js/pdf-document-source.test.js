import assert from 'node:assert/strict';
import test from 'node:test';
import { obtenerDocumentoPdf, PdfSourceError } from '../../resources/js/pdf-document-source.js';

test('carga los bytes del PDF con la sesión del mismo origen y admite cancelar la petición', async t => {
    const controller = new AbortController();
    const bytes = new TextEncoder().encode('%PDF-1.4\nContenido');
    t.mock.method(globalThis, 'fetch', async (url, options) => {
        assert.equal(url, '/bancos/archivos/1?inline=1');
        assert.equal(options.credentials, 'same-origin');
        assert.equal(options.headers.Accept, 'application/pdf');
        assert.equal(options.signal, controller.signal);
        return new Response(bytes, { headers: { 'Content-Type': 'application/pdf' } });
    });
    assert.deepEqual(await obtenerDocumentoPdf('/bancos/archivos/1?inline=1', { signal: controller.signal }), bytes);
});

for (const status of [401, 403, 404, 500]) {
    test(`informa del error HTTP ${status} sin entregar contenido inválido al visor`, async t => {
        t.mock.method(globalThis, 'fetch', async () => new Response('Error', { status }));
        await assert.rejects(obtenerDocumentoPdf('/pdf'), PdfSourceError);
    });
}

test('detecta cuando la sesión redirige a la página de inicio de sesión', async t => {
    t.mock.method(globalThis, 'fetch', async () => ({ status: 200, redirected: true, url: 'https://example.test/login', ok: true }));
    await assert.rejects(obtenerDocumentoPdf('/pdf'), /La sesión terminó/);
});

test('rechaza HTML aunque el servidor lo entregue con estado 200', async t => {
    t.mock.method(globalThis, 'fetch', async () => new Response('<html>Iniciar sesión</html>'));
    await assert.rejects(obtenerDocumentoPdf('/pdf'), /no es un PDF/);
});

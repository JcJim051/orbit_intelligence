<?php

namespace App\Http\Controllers\Micrositio;

use App\Http\Controllers\Controller;
use App\Models\MicrositioHero;
use App\Services\Micrositio\ContenidoMicrositio;
use App\Services\Micrositio\PlanEstadisticoMicrositio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlanEstadisticoController extends Controller
{
    public function __construct(
        private readonly ContenidoMicrositio $contenido,
        private readonly PlanEstadisticoMicrositio $plan,
    ) {}

    public function show(Request $request): View
    {
        $preview = $this->preview($request);
        $contenido = $this->contenido->armar($preview);

        return view('micrositio.plan-estadistico', [
            'contenido' => $contenido,
            'plan' => $this->plan->presentar(
                $preview,
                $contenido['publicaciones'],
                mb_substr(trim((string) $request->query('doc_q', '')), 0, 120),
                max(1, (int) $request->query('doc_page', 1)),
            ),
        ]);
    }

    public function archivo(Request $request, string $cual): StreamedResponse
    {
        $archivo = $this->plan->archivoPublico($this->preview($request), $cual);
        abort_unless($archivo !== null, 404);
        $path = $archivo['path'];
        $nombre = $archivo['nombre'];

        if ($request->boolean('inline')) {
            abort_unless(strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf' && Storage::disk('local')->mimeType($path) === 'application/pdf', 415);

            return Storage::disk('local')->response($path, $nombre, [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
            ], 'inline');
        }

        return Storage::disk('local')->download($path, $nombre);
    }

    private function preview(Request $request): bool
    {
        return $request->boolean('preview') && ($request->user()?->can('update', MicrositioHero::class) ?? false);
    }
}

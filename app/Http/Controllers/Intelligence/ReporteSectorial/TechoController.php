<?php

namespace App\Http\Controllers\Intelligence\ReporteSectorial;

use App\Filament\Pages\Workspace;
use App\Http\Controllers\Controller;
use App\Models\Dependencia;
use App\Models\FuenteFinanciacion;
use App\Models\Proyecto;
use App\Models\Seguimiento;
use App\Models\Techo;
use App\Services\Intelligence\ReporteSectorial\CalculadoraTechos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TechoController extends Controller
{
    public function create(Request $request, Seguimiento $seguimiento, Dependencia $dependencia, int|string $proyecto): View
    {
        $proyecto = Proyecto::query()->withoutGlobalScopes()->findOrFail($proyecto);
        $this->authorize('crearManual', [Techo::class, $seguimiento, $dependencia]);
        $this->asegurarProyectoDeDependencia($dependencia, $proyecto);

        $fuentesUsadas = Techo::query()
            ->withoutGlobalScopes()
            ->where('seguimiento_id', $seguimiento->id)
            ->where('proyecto_id', $proyecto->id)
            ->where('dependencia_id', $dependencia->id)
            ->pluck('fuente_financiacion_id');

        return view('intelligence.reporte-sectorial.techos.create', [
            'seguimiento' => $seguimiento,
            'dependencia' => $dependencia,
            'proyecto' => $proyecto,
            'techosActuales' => Techo::query()
                ->withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->where('seguimiento_id', $seguimiento->id)
                ->where('proyecto_id', $proyecto->id)
                ->where('dependencia_id', $dependencia->id)
                ->with(['fuente', 'historial.usuario'])
                ->orderBy('fuente_financiacion_id')
                ->get(),
            'fuentes' => FuenteFinanciacion::query()
                ->where('activo', true)
                ->whereNotIn('id', $fuentesUsadas)
                ->orderBy('codigo')
                ->orderBy('nombre')
                ->get(),
        ]);
    }

    public function store(Request $request, Seguimiento $seguimiento, Dependencia $dependencia, int|string $proyecto, CalculadoraTechos $calculadora): RedirectResponse
    {
        $proyecto = Proyecto::query()->withoutGlobalScopes()->findOrFail($proyecto);
        $this->authorize('crearManual', [Techo::class, $seguimiento, $dependencia]);
        $this->asegurarProyectoDeDependencia($dependencia, $proyecto);

        $datos = $request->validate([
            'techos' => ['required', 'array', 'min:1', 'max:30'],
            'techos.*.fuente_financiacion_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('fuentes_financiacion', 'id')->where(fn ($query) => $query->where('activo', true)->whereNull('deleted_at')),
            ],
            'techos.*.valor' => ['required', 'numeric', 'gt:0', 'max:999999999999999999'],
            'techos.*.comprometido' => ['required', 'numeric', 'min:0', 'lte:techos.*.valor'],
            'techos.*.obligado' => ['required', 'numeric', 'min:0', 'lte:techos.*.comprometido'],
            'motivo' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'techos.*.fuente_financiacion_id.distinct' => 'Cada fuente de financiación solo puede agregarse una vez.',
            'techos.*.valor.gt' => 'El techo debe ser mayor que cero.',
            'techos.*.comprometido.lte' => 'El comprometido no puede superar el asignado.',
            'techos.*.obligado.lte' => 'El obligado no puede superar el comprometido.',
        ]);

        $calculadora->crearManuales(
            $seguimiento,
            $proyecto,
            $dependencia,
            $datos['techos'],
            $datos['motivo'],
            $request->user(),
        );

        return redirect(Workspace::getUrl([
            'workspace' => 'seguimiento-dependencia-reportar',
            'record' => $dependencia->id,
            'seguimiento' => $seguimiento->id,
        ]))->with('status', 'Techos creados. El proyecto ya está habilitado para reportar en este corte.');
    }

    /**
     * Ajuste manual excepcional (solo Gerencia), con motivo y soporte obligatorios. Queda en techo_historial.
     */
    public function ajustar(Request $request, Techo $techo, CalculadoraTechos $calculadora): RedirectResponse
    {
        $this->authorize('ajustar', $techo);

        $datos = $request->validate([
            'valor' => ['required', 'numeric', 'min:0'],
            'comprometido' => ['required', 'numeric', 'min:0', 'lte:valor'],
            'obligado' => ['required', 'numeric', 'min:0', 'lte:comprometido'],
            'motivo' => ['required', 'string', 'min:10', 'max:2000'],
            'soporte' => ['required', 'file', 'max:20480'],
        ]);

        $calculadora->ajustar(
            $techo,
            (float) $datos['valor'],
            (float) $datos['comprometido'],
            (float) $datos['obligado'],
            $datos['motivo'],
            $request->file('soporte'),
            $request->user(),
        );

        return back()->with('status', 'Techo ajustado y registrado en el historial.');
    }

    public function destroy(Request $request, Techo $techo, CalculadoraTechos $calculadora): RedirectResponse
    {
        $this->authorize('retirar', $techo);

        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $seguimientoId = $techo->seguimiento_id;
        $proyectoId = $techo->proyecto_id;
        $dependenciaId = $techo->dependencia_id;
        $calculadora->retirar($techo, $datos['motivo'], $request->user());

        $quedanFuentes = Techo::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('seguimiento_id', $seguimientoId)
            ->where('proyecto_id', $proyectoId)
            ->where('dependencia_id', $dependenciaId)
            ->exists();

        if ($quedanFuentes) {
            return redirect()->route('intelligence.reporte-mensual.techos.create-manual', [$seguimientoId, $dependenciaId, $proyectoId])
                ->with('status', 'Fuente retirada. El cambio quedó registrado en el historial.');
        }

        return redirect(Workspace::getUrl([
            'workspace' => 'seguimiento-dependencia-reportar',
            'record' => $dependenciaId,
            'seguimiento' => $seguimientoId,
        ]))->with('status', 'Se retiró la última fuente del proyecto. Puede crear una nueva desde este listado.');
    }

    private function asegurarProyectoDeDependencia(Dependencia $dependencia, Proyecto $proyecto): void
    {
        abort_unless($dependencia->proyectos()->withoutGlobalScopes()->whereKey($proyecto->id)->exists(), 404);
    }
}

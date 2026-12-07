<?php

namespace App\Http\Middleware;

use App\Services\Bancos\HorarioRecepcionBanco;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBankReceivingHours
{
    public function __construct(private HorarioRecepcionBanco $horario) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->horario->exigirAbierto();

        return $next($request);
    }
}

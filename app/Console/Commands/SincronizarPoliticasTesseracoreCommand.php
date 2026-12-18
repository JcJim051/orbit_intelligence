<?php

namespace App\Console\Commands;

use App\Models\MicrositioPolitica;
use App\Services\Micrositio\SincronizarPoliticaTesseracore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use JsonException;

class SincronizarPoliticasTesseracoreCommand extends Command
{
    protected $signature = 'micrositio:sincronizar-politicas {politica? : Identificador local de una política vinculada} {--vinculos= : JSON del cruce revisado por slug e ID de API} {--borrador : Actualizar sin modificar la publicación actual}';

    protected $aliases = ['micrositio:sincronizar-primera-infancia'];

    protected $description = 'Actualiza las políticas vinculadas desde la API y conserva sus documentos locales';

    public function handle(SincronizarPoliticaTesseracore $sincronizador): int
    {
        $vinculos = [];
        if ($this->option('vinculos')) {
            $archivo = (string) $this->option('vinculos');
            if ($this->argument('politica') !== null || ! is_file($archivo) || filesize($archivo) > 262144) {
                $this->error('Use un JSON de vínculos de hasta 256 KB, sin indicar una política individual.');

                return self::FAILURE;
            }
            try {
                $contenido = json_decode(file_get_contents($archivo), true, 32, JSON_THROW_ON_ERROR);
                $vinculos = Validator::make(['vinculos' => $contenido['mapping_candidates'] ?? $contenido], [
                    'vinculos' => ['required', 'array', 'max:1000'],
                    'vinculos.*.local_slug' => ['required', 'string', 'distinct', 'exists:micrositio_politicas,slug'],
                    'vinculos.*.api_id' => ['required', 'integer', 'min:1', 'distinct'],
                ])->validate()['vinculos'];
            } catch (JsonException|ValidationException $exception) {
                $this->error('El archivo de vínculos no es válido: '.$exception->getMessage());

                return self::FAILURE;
            }
        }
        $id = $this->argument('politica');
        $consulta = MicrositioPolitica::query()->orderBy('id');
        if ($vinculos !== []) {
            $consulta->whereIn('slug', array_column($vinculos, 'local_slug'));
        } elseif ($id !== null) {
            $consulta->whereKey($id);
        } else {
            $consulta->whereNotNull('tesseracore->policy_id');
        }
        $politicas = $consulta->get();
        if ($politicas->isEmpty()) {
            $this->line($id !== null ? 'No existe esa política local.' : 'No hay políticas vinculadas a la API.');

            return $id !== null ? self::FAILURE : self::SUCCESS;
        }
        $porSlug = array_column($vinculos, 'api_id', 'local_slug');
        $fallo = false;
        foreach ($politicas as $politica) {
            for ($intento = 0; $intento < 3; $intento++) {
                try {
                    $sincronizador->sincronizar($politica,
                        actualizarPublicacion: ! $this->option('borrador'),
                        idApi: isset($porSlug[$politica->slug]) ? (int) $porSlug[$politica->slug] : null);
                    $this->info('Política '.$politica->getKey().' actualizada: '.$politica->nombre);
                    break;
                } catch (ValidationException $exception) {
                    $espera = $sincronizador->segundosDeEspera();
                    if ($espera > 0 && $espera <= 60 && $intento < 2) {
                        $this->warn('La API solicita esperar '.$espera.' segundos. Se reanudará la política '.$politica->getKey().'.');
                        Sleep::for($espera)->seconds();

                        continue;
                    }
                    $fallo = true;
                    $mensaje = collect($exception->errors())->flatten()->implode(' ');
                    Log::warning('No se actualizó la política desde la API.', ['politica_id' => $politica->getKey(), 'motivo' => $mensaje]);
                    $this->error('Política '.$politica->getKey().': '.$mensaje);
                    if ($espera > 0) {
                        return self::FAILURE;
                    }
                    break;
                }
            }
        }

        return $fallo ? self::FAILURE : self::SUCCESS;
    }
}

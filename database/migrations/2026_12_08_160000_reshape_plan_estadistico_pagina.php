<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('micrositio_planes_estadisticos', function (Blueprint $table): void {
            $table->string('hero_eyebrow')->nullable();
            $table->string('hero_enfasis')->nullable();
            $table->boolean('mostrar_mapa')->default(true);
            $table->string('fases_fuente')->nullable();
            $table->json('diagnostico_items')->nullable();
            $table->string('diagnostico_caja_titulo')->nullable();
            $table->text('diagnostico_caja_texto')->nullable();
            $table->string('diagnostico_fuente')->nullable();
            $table->json('tarjetas')->nullable();
            $table->string('normas_fuente')->nullable();
            $table->text('gobernanza_intro')->nullable();
            $table->string('gobernanza_fuente')->nullable();
            $table->string('gobernanza_caja_titulo')->nullable();
            $table->text('gobernanza_caja_texto')->nullable();
            $table->string('video_titulo')->nullable();
            $table->text('video_descripcion')->nullable();
            $table->string('video_url', 500)->nullable();
            $table->string('video_archivo_path')->nullable();
            $table->string('video_poster_path')->nullable();
            $table->string('video_pie')->nullable();
            $table->string('enlaces_titulo')->nullable();
            $table->string('enlaces_subtitulo')->nullable();
            $table->json('enlaces')->nullable();
        });

        Schema::table('micrositio_planes_estadisticos', function (Blueprint $table): void {
            $table->dropColumn(['glosario', 'accesos', 'hero_boton', 'hero_boton_ancla']);
        });
    }

    public function down(): void
    {
        Schema::table('micrositio_planes_estadisticos', function (Blueprint $table): void {
            $table->string('hero_boton')->nullable();
            $table->string('hero_boton_ancla', 80)->nullable();
            $table->json('accesos')->nullable();
            $table->json('glosario')->nullable();
        });

        Schema::table('micrositio_planes_estadisticos', function (Blueprint $table): void {
            $table->dropColumn([
                'hero_eyebrow', 'hero_enfasis', 'mostrar_mapa', 'fases_fuente',
                'diagnostico_items', 'diagnostico_caja_titulo', 'diagnostico_caja_texto', 'diagnostico_fuente',
                'tarjetas', 'normas_fuente', 'gobernanza_intro', 'gobernanza_fuente',
                'gobernanza_caja_titulo', 'gobernanza_caja_texto',
                'video_titulo', 'video_descripcion', 'video_url', 'video_archivo_path', 'video_poster_path', 'video_pie',
                'enlaces_titulo', 'enlaces_subtitulo', 'enlaces',
            ]);
        });
    }
};

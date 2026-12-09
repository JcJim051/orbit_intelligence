<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, string> */
    private const PALETA = [
        '#008C3A' => 'verde',
        '#1F5FA8' => 'azul',
        '#8A5E12' => 'ocre',
        '#8E2C48' => 'vino',
        '#1B6F77' => 'petroleo',
        '#212F3C' => 'pizarra',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('micrositio_minibanners')) {
            return;
        }

        if (! Schema::hasColumn('micrositio_minibanners', 'color_modo')) {
            Schema::table('micrositio_minibanners', function (Blueprint $table) {
                $table->string('color_modo', 20)->default('verde');
            });
        }

        foreach (DB::table('micrositio_minibanners')->orderBy('id')->get() as $fila) {
            $hex = strtoupper(trim((string) $fila->color_circulo));
            DB::table('micrositio_minibanners')->where('id', $fila->id)->update([
                'color_modo' => self::PALETA[$hex] ?? 'personalizado',
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('micrositio_minibanners') || ! Schema::hasColumn('micrositio_minibanners', 'color_modo')) {
            return;
        }

        Schema::table('micrositio_minibanners', function (Blueprint $table) {
            $table->dropColumn('color_modo');
        });
    }
};

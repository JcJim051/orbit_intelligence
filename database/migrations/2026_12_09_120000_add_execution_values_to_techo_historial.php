<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('techo_historial', function (Blueprint $table): void {
            $table->decimal('comprometido_anterior', 20, 2)->nullable()->after('valor_nuevo');
            $table->decimal('comprometido_nuevo', 20, 2)->nullable()->after('comprometido_anterior');
            $table->decimal('obligado_anterior', 20, 2)->nullable()->after('comprometido_nuevo');
            $table->decimal('obligado_nuevo', 20, 2)->nullable()->after('obligado_anterior');
        });

        DB::table('techos')
            ->where(fn ($query) => $query
                ->whereNotNull('valor_comprometido_manual')
                ->orWhereNotNull('valor_obligado_manual'))
            ->orderBy('id')
            ->chunkById(200, function ($techos): void {
                foreach ($techos as $techo) {
                    $historialId = DB::table('techo_historial')
                        ->where('techo_id', $techo->id)
                        ->where('origen', 'ajuste_manual')
                        ->orderByDesc('id')
                        ->value('id');

                    if ($historialId === null) {
                        continue;
                    }

                    DB::table('techo_historial')->where('id', $historialId)->update([
                        'comprometido_nuevo' => $techo->valor_comprometido_manual,
                        'obligado_nuevo' => $techo->valor_obligado_manual,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('techo_historial', function (Blueprint $table): void {
            $table->dropColumn([
                'comprometido_anterior',
                'comprometido_nuevo',
                'obligado_anterior',
                'obligado_nuevo',
            ]);
        });
    }
};

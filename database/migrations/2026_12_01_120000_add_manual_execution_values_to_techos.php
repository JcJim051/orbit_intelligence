<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('techos', function (Blueprint $table): void {
            $table->decimal('valor_comprometido_manual', 20, 2)->nullable()->after('valor');
            $table->decimal('valor_obligado_manual', 20, 2)->nullable()->after('valor_comprometido_manual');
        });
    }

    public function down(): void
    {
        Schema::table('techos', function (Blueprint $table): void {
            $table->dropColumn(['valor_comprometido_manual', 'valor_obligado_manual']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_requests', function (Blueprint $table): void {
            $table->date('fecha_radicacion')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bank_requests', function (Blueprint $table): void {
            $table->dropColumn('fecha_radicacion');
        });
    }
};

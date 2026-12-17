<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('micrositio_minibanners', function (Blueprint $table) {
            $table->string('color_circulo', 7)->default('#008C3A')->after('icono_path');
            $table->string('credito', 180)->nullable()->after('color_circulo');
        });
    }

    public function down(): void
    {
        Schema::table('micrositio_minibanners', function (Blueprint $table) {
            $table->dropColumn(['color_circulo', 'credito']);
        });
    }
};

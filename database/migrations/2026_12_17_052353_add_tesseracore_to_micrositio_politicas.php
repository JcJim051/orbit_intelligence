<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('micrositio_politicas', function (Blueprint $table) {
            $table->json('tesseracore')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('micrositio_politicas', function (Blueprint $table) {
            $table->dropColumn('tesseracore');
        });
    }
};

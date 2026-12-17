<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('micrositio_minibanners', function (Blueprint $table) {
            $table->id();
            $table->string('titulo', 120);
            $table->string('url', 500);
            $table->boolean('nueva_pestana')->default(false);
            $table->string('imagen_path')->nullable();
            $table->string('icono', 40)->nullable();
            $table->string('icono_path')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('micrositio_minibanners');
    }
};

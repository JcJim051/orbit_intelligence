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
        Schema::create('bank_receiving_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('restriction_enabled')->default(true);
            $table->string('opens_at', 5)->default('08:00');
            $table->string('closes_at', 5)->default('15:00');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_receiving_settings');
    }
};

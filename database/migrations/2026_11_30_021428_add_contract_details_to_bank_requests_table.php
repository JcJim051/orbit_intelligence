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
        Schema::table('bank_requests', function (Blueprint $table) {
            $table->string('contract_type', 10)->nullable();
            $table->string('contract_reference', 150)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bank_requests', function (Blueprint $table) {
            $table->dropColumn(['contract_type', 'contract_reference']);
        });
    }
};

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
        Schema::table('partners', function (Blueprint $table): void {
            $table->string('legal_name');
            $table->string('bank_name');
            $table->string('bank_account');
            $table->string('iban');
            $table->string('bic');
            $table->string('cookies')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table): void {
            $table->dropColumn(['legal_name', 'bank_name', 'bank_account', 'iban', 'bic', 'cookies']);
        });
    }
};

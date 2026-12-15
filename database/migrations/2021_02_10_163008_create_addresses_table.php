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
        Schema::create('addresses', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('user_id')->unsigned();
            $table->string('name');
            $table->string('tax_type')->default('CIF'); // 'CIF','NIF','NIE','Pasaporte','Extranjero'
            $table->string('tax_id', 32);
            $table->string('street');
            $table->string('street_address', 100);
            $table->string('zip', 100);
            $table->string('city', 100);
            $table->string('state');
            $table->string('country');
            $table->string('ofcont')->nullable();
            $table->string('gestor')->nullable();
            $table->string('untram')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('addresses');
    }
};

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
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('checkout_id')->unsigned()->unique();
            $table->bigInteger('address_id')->unsigned();
            $table->string('number', 36)->nullable();
            $table->string('order')->nullable();
            $table->string('concept')->nullable();
            $table->datetime('billed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};

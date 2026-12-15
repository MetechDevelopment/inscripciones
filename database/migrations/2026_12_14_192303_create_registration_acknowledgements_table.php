<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_acknowledgements', function (Blueprint $table): void {
            $table->id();
            $table->char('recipient_hash', 64);
            $table->unsignedBigInteger('product_id');
            $table->timestamp('created_at');
            $table->unique(['recipient_hash', 'product_id'], 'acknowledgement_recipient_product_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_acknowledgements');
    }
};

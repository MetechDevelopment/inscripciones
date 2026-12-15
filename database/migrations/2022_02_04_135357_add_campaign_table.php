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
        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('folder');
            $table->string('image')->nullable();
            $table->unsignedBigInteger('partner_id');
            $table->foreign('partner_id')
                ->references('id')
                ->on('partners')->onDelete('cascade');
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->foreign('campaign_id')
                ->references('id')
                ->on('campaigns')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['campaign_id']);
        });
    }
};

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
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->integer('paid_code_counter')->nullable()->default(null);
        });

        Schema::table('registrations', function (Blueprint $table): void {
            $table->string('paid_code')->nullable()->unique();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table): void {
            $table->dropUnique(['paid_code']);
            $table->dropColumn('paid_code');
        });

        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropColumn('paid_code_counter');
        });
    }
};

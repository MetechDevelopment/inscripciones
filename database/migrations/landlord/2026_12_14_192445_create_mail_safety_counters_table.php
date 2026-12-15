<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_safety_counters', function (Blueprint $table): void {
            $table->string('key', 100)->primary();
            $table->unsignedInteger('hits')->default(0);
            $table->timestamp('expires_at')->index();
            $table->timestamp('blocked_until')->nullable();
            $table->unsignedTinyInteger('alert_level')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_safety_counters');
    }
};

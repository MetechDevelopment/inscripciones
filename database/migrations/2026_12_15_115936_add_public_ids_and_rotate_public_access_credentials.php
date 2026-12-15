<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['users', 'campaigns', 'products', 'checkouts', 'registrations', 'addresses'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->ulid('public_id')->nullable()->unique();
            });

            DB::table($name)->orderBy('id')->chunkById(500, function ($records) use ($name): void {
                foreach ($records as $record) {
                    $attributes = ['public_id' => strtolower((string) Str::ulid())];
                    if ($name === 'checkouts') {
                        $attributes['token'] = Str::random(64);
                    } elseif ($name === 'registrations') {
                        $attributes['unique_id'] = Str::random(64);
                    }
                    DB::table($name)->where('id', $record->id)->update($attributes);
                }
            });

            Schema::table($name, function (Blueprint $table): void {
                $table->ulid('public_id')->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropUnique(['public_id']);
                $table->dropColumn('public_id');
            });
        }
    }
};

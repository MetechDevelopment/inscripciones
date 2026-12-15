<?php

use App\Models\Product;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // SQLite must toggle foreign_keys outside the rebuild transaction.
    public $withinTransaction = false;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $connection = Schema::getConnection();

        if ($connection->getDriverName() === 'sqlite') {
            $this->rebuildForSqlite($connection);

            return;
        }

        Schema::table('discounts', function (Blueprint $table): void {
            $table->morphs('discountable');
            $table->tinyInteger('value')->unsigned();
            $table->string('type')->default('percentage');
            $table->string('concept')->nullable();
            $table->boolean('automatic')->default(false);
            $table->boolean('cumulable')->default(false);
            $table->smallInteger('min_amount')->default(0);
            $table->tinyInteger('min_quantity')->default(0);
            $table->dropForeign('discounts_product_id_foreign');
            $table->dropColumn('product_id');
            $table->dropColumn('quantity');
        });
    }

    private function rebuildForSqlite(Connection $connection): void
    {
        throw_if($connection->getPdo()->inTransaction(), RuntimeException::class, 'The SQLite discounts rebuild must start outside a transaction.');

        $schema = $connection->getSchemaBuilder();
        $foreignKeysEnabled = (bool) $connection->scalar('PRAGMA foreign_keys');

        // Dropping the old table with enforcement on would cascade-delete deals.
        $schema->disableForeignKeyConstraints();

        try {
            $connection->transaction(function () use ($connection, $schema): void {
                $schema->create('discounts_rebuild', function (Blueprint $table): void {
                    $table->id();
                    $table->string('code');
                    $table->tinyInteger('uses')->unsigned()->default(0);
                    $table->dateTime('due_at')->nullable();
                    $table->timestamps();
                    $table->morphs('discountable', 'discounts_discountable_type_discountable_id_index');
                    $table->tinyInteger('value')->unsigned();
                    $table->string('type')->default('percentage');
                    $table->string('concept')->nullable();
                    $table->boolean('automatic')->default(false);
                    $table->boolean('cumulable')->default(false);
                    $table->smallInteger('min_amount')->default(0);
                    $table->tinyInteger('min_quantity')->default(0);
                });

                $sequence = $connection->table('sqlite_sequence')->where('name', 'discounts')->value('seq');

                // Legacy quantity was the percentage; product_id becomes the morph target.
                $connection->table('discounts_rebuild')->insertUsing(
                    ['id', 'code', 'uses', 'due_at', 'created_at', 'updated_at', 'discountable_id', 'discountable_type', 'value'],
                    $connection->table('discounts')
                        ->select('id', 'code', 'uses', 'due_at', 'created_at', 'updated_at', 'product_id')
                        ->selectRaw('?, quantity', [Product::class])
                );

                $schema->drop('discounts');
                $schema->rename('discounts_rebuild', 'discounts');

                if ($sequence !== null) {
                    $connection->table('sqlite_sequence')->updateOrInsert(['name' => 'discounts'], ['seq' => $sequence]);
                }

                throw_if($connection->select('PRAGMA foreign_key_check') !== [], RuntimeException::class, 'The SQLite discounts rebuild would leave invalid foreign keys.');
            });
        } finally {
            if ($foreignKeysEnabled) {
                $schema->enableForeignKeyConstraints();
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};

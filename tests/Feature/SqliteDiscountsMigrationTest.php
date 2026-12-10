<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SqliteDiscountsMigrationTest extends TestCase
{
    public function test_the_sqlite_rebuild_preserves_discounts_and_linked_deals(): void
    {
        $migration = '2022_05_19_100110_modify_discounts_table.php';
        $earlierMigrations = array_filter(
            glob(database_path('migrations/*.php')),
            fn(string $file): bool => basename($file) < $migration
        );

        // Start another empty in-memory connection and run the real migrations up to the old schema.
        DB::purge('tenant');
        Schema::clearResolvedInstance('db.schema');
        $this->assertSame(0, Artisan::call('migrate', ['--realpath' => true, '--path' => array_values($earlierMigrations)]));
        $database = DB::connection('tenant');
        $timestamp = '2022-05-01 09:00:00';
        $productId = $database->table('products')->insertGetId([
            'product_id' => 'legacy-product',
            'name' => 'Legacy Product',
            'start_date' => $timestamp,
            'end_date' => $timestamp,
        ]);
        $checkoutId = $database->table('checkouts')->insertGetId([
            'user_id' => 1,
            'product_id' => $productId,
            'method' => 'test',
            'token' => 'legacy-checkout',
        ]);
        $discount = [
            'id' => 41,
            'code' => 'LEGACY',
            'uses' => 2,
            'due_at' => '2022-06-01 10:00:00',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
        $database->table('discounts')->insert($discount + ['quantity' => 25, 'product_id' => $productId]);
        $database->table('discounts')->insert([
            'id' => 100,
            'code' => 'DELETED',
            'quantity' => 10,
            'product_id' => $productId,
        ]);
        $database->table('discounts')->where('id', 100)->delete();
        $deal = [
            'id' => 5,
            'checkout_id' => $checkoutId,
            'discount_id' => $discount['id'],
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
        $database->table('deals')->insert($deal);

        $this->assertSame(0, Artisan::call('migrate', ['--path' => ['database/migrations/' . $migration]]));

        $this->assertDatabaseHas('discounts', $discount + [
            'discountable_id' => $productId,
            'discountable_type' => Product::class,
            'value' => 25,
            'type' => 'percentage',
            'concept' => null,
            'automatic' => false,
            'cumulable' => false,
            'min_amount' => 0,
            'min_quantity' => 0,
        ]);
        $this->assertFalse(Schema::hasColumn('discounts', 'product_id'));
        $this->assertFalse(Schema::hasColumn('discounts', 'quantity'));
        $this->assertSame([], $database->select('PRAGMA foreign_key_list(discounts)'));
        $this->assertSame(
            ['discountable_type', 'discountable_id'],
            array_column($database->select('PRAGMA index_info(discounts_discountable_type_discountable_id_index)'), 'name')
        );
        $this->assertDatabaseHas('deals', $deal);
        $this->assertSame([], $database->select('PRAGMA foreign_key_check'));
        $this->assertSame(1, (int) $database->scalar('PRAGMA foreign_keys'));

        $newDiscountId = $database->table('discounts')->insertGetId([
            'code' => 'NEW',
            'discountable_type' => Product::class,
            'discountable_id' => $productId,
            'value' => 10,
        ]);
        $this->assertSame(101, $newDiscountId);

        $database->table('discounts')->where('id', $discount['id'])->update(['id' => 42]);
        $this->assertDatabaseHas('deals', ['id' => $deal['id'], 'discount_id' => 42]);
        $database->table('discounts')->where('id', 42)->delete();
        $this->assertDatabaseMissing('deals', ['id' => $deal['id']]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');
        $database->table('deals')->insert(['checkout_id' => $checkoutId, 'discount_id' => 42]);
    }
}

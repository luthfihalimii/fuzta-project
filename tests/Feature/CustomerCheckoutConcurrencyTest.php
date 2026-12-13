<?php

namespace Tests\Feature;

use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Ordering\Actions\CreateCustomerOrder;
use App\Modules\Ordering\Data\CustomerOrderData;
use App\Modules\Ordering\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Pola PurchaseConcurrencyTest: dua proses nyata dengan Idempotency-Key sama
 * harus menghasilkan tepat satu order (cek unique constraint + findExisting).
 */
class CustomerCheckoutConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_concurrent_checkouts_with_same_key_create_one_order(): void
    {
        $branch = Branch::factory()->create(['opens_at' => '00:00', 'closes_at' => '23:59']);
        $product = Product::factory()->create(['weight_grams' => 500, 'base_price' => 50000]);
        $product->branches()->attach($branch, ['is_available' => true]);

        $this->assertSame([0, 0], $this->checkoutInTwoProcesses($branch, $product, ['concurrent-key', 'concurrent-key']));
        $this->assertSame(1, Order::where('idempotency_key', 'concurrent-key')->count());
        $this->assertSame(1, Order::first()->items()->count());
        $this->assertSame(100000, Order::first()->total);
    }

    public function test_concurrent_checkouts_cannot_reserve_the_same_ingredients(): void
    {
        $branch = Branch::factory()->create(['opens_at' => '00:00', 'closes_at' => '23:59']);
        $product = Product::factory()->create(['base_price' => 50000]);
        $product->branches()->attach($branch, ['is_available' => true]);
        $ingredient = Ingredient::factory()->create();
        $balance = StockBalance::factory()->for($branch)->for($ingredient)->create(['quantity' => 10]);
        Recipe::factory()->for($product, 'recipeable')->create()->items()
            ->create(['ingredient_id' => $ingredient->id, 'quantity' => 5]);

        $this->assertSame([0, 2], $this->checkoutInTwoProcesses($branch, $product, ['stock-1', 'stock-2']));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame(10, $balance->fresh()->quantity);
        $this->assertSame(0, $balance->fresh()->availableQuantity());
    }

    /** @param array{string, string} $keys */
    private function checkoutInTwoProcesses(Branch $branch, Product $product, array $keys): array
    {
        $pids = [];
        $exitCodes = [];

        foreach ($keys as $key) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid);

            if ($pid === 0) {
                try {
                    DB::purge();
                    DB::reconnect();
                    Date::setTestNow(CarbonImmutable::parse('2026-11-01 12:00', 'Asia/Jakarta'));

                    app(CreateCustomerOrder::class)(new CustomerOrderData(
                        branchId: $branch->id,
                        fulfillment: 'pickup',
                        customerName: 'Budi',
                        customerPhone: '081234567890',
                        note: null,
                        deliveryAddress: null,
                        deliveryAreaId: null,
                        courierName: null,
                        courierService: null,
                        items: [['product_id' => $product->id, 'quantity' => 2]],
                        idempotencyKey: $key,
                    ), deliveryFee: 0);
                } catch (ValidationException $exception) {
                    exit(array_key_exists('stock', $exception->errors()) ? 2 : 1);
                } catch (\Throwable) {
                    exit(1);
                }

                exit(0);
            }

            $pids[] = $pid;
        }

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            $exitCodes[] = pcntl_wexitstatus($status);
        }

        sort($exitCodes);

        return $exitCodes;
    }
}

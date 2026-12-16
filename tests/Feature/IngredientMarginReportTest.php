<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Enums\PaymentEventType;
use App\Modules\Purchasing\Models\Purchase;
use App\Modules\Purchasing\Models\PurchaseItem;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class IngredientMarginReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_margin_uses_wib_order_dates_and_prior_receipts_from_the_consuming_branch(): void
    {
        $branch = Branch::factory()->create();
        $otherBranch = Branch::factory()->create();
        $owner = User::factory()->owner()->create();
        $dough = Ingredient::factory()->create();
        $topping = Ingredient::factory()->create();
        $day = CarbonImmutable::parse('2026-12-10 00:15', 'Asia/Jakarta');
        $order = Order::factory()->paid()->for($branch)->create([
            'status' => OrderStatus::Completed,
            'complete_recipe_coverage' => true,
            'created_at' => $day->utc(),
            'subtotal' => 100000,
            'delivery_fee' => 20000,
            'total' => 115000,
        ]);

        $this->receipt($owner, $branch, $dough, 9999, 6, $day->subDay());
        $this->receipt($owner, $branch, $dough, 1001, 5, $day);
        $this->receipt($owner, $branch, $topping, 315, 100, $day);
        $this->receipt($owner, $otherBranch, $dough, 10000, 6, $day);
        $this->receipt($owner, $branch, $dough, 90000, 6, $day, receivedDate: $day->addDay());
        $this->movement($owner, $order, $dough, -1, $day->addMinutes(5), StockMovementType::Consumption);
        $this->movement($owner, $order, $topping, -2, $day->addMinutes(5), StockMovementType::Consumption);
        $this->receipt($owner, $branch, $dough, 20000, 6, $day->addDay(), receivedDate: $day);

        $order->payment->update(['paid_at' => $day->utc()]);
        $order->payment->refunds()->create([
            'actor_id' => $owner->id,
            'amount' => 23000,
            'reference' => 'PARTIAL',
            'reason' => 'Refund barang dan ongkir.',
            'refunded_at' => $day->addDay()->utc(),
        ]);
        $order->payment->events()->forceCreate([
            'type' => PaymentEventType::LatePaid,
            'amount' => 115000,
            'actor_id' => $owner->id,
            'reason' => 'Dana tambahan.',
            'created_at' => $day->addDays(2)->utc(),
        ]);
        $order->payment->refunds()->create([
            'actor_id' => $owner->id,
            'amount' => 115000,
            'reference' => 'LATE-PAID',
            'reason' => 'Pengembalian dana tambahan.',
            'refunded_at' => $day->addDays(3)->utc(),
        ]);

        $path = '/admin/reports/sales?from=2026-12-10&to=2026-12-10';
        $this->actingAs($owner)->get("$path&branch={$branch->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('ingredient_margin.order_count', 1)
                ->where('ingredient_margin.net_revenue', 76000)
                ->where('ingredient_margin.known_ingredient_cost', 207)
                ->where('ingredient_margin.gross_margin', 75794)
                ->where('ingredient_margin.incomplete_orders', 0)
                ->where('sales.gross_sales', 115000)
                ->where('sales.refunds_recorded', 0));

        $this->get("$path&branch={$otherBranch->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('ingredient_margin.order_count', 0)
                ->where('ingredient_margin.gross_margin', null));

        $cashier = User::factory()->cashier()->for($branch)->create();
        $this->actingAs($cashier)->get("$path&branch={$branch->id}")->assertForbidden();
    }

    public function test_void_keeps_consumed_cost_and_reversal_can_restore_it_without_receipt_evidence(): void
    {
        $branch = Branch::factory()->create();
        $owner = User::factory()->owner()->create();
        $ingredient = Ingredient::factory()->create();
        $unpriced = Ingredient::factory()->create();
        $day = CarbonImmutable::parse('2026-12-10 10:00', 'Asia/Jakarta');
        $this->receipt($owner, $branch, $ingredient, 4000, 4, $day->subDay());

        $order = Order::factory()->voided()->for($branch)->create([
            'created_at' => $day->utc(),
            'complete_recipe_coverage' => true,
        ]);
        $this->movement($owner, $order, $ingredient, -2, $day, StockMovementType::Consumption);

        $returned = Order::factory()->voided()->for($branch)->create([
            'created_at' => $day->utc(),
            'complete_recipe_coverage' => true,
        ]);
        $this->movement($owner, $returned, $unpriced, -2, $day, StockMovementType::Consumption);
        $this->movement($owner, $returned, $unpriced, 2, $day->addDay(), StockMovementType::ConsumptionReversal);

        $path = "/admin/reports/sales?from=2026-12-10&to=2026-12-10&branch={$branch->id}";
        $this->actingAs($owner)->get($path)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('ingredient_margin.order_count', 2)
                ->where('ingredient_margin.net_revenue', 0)
                ->where('ingredient_margin.known_ingredient_cost', 2000)
                ->where('ingredient_margin.gross_margin', -2000)
                ->where('ingredient_margin.incomplete_orders', 0));

        $unverifiable = Order::factory()->paid()->for($branch)->create([
            'created_at' => $day->utc(),
            'complete_recipe_coverage' => true,
        ]);
        $this->movement($owner, $unverifiable, $unpriced, -2, $day, StockMovementType::Consumption);
        Order::factory()->paid()->for($branch)->create([
            'created_at' => $day->utc(),
            'complete_recipe_coverage' => true,
        ]);

        $this->get($path)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('ingredient_margin.order_count', 4)
                ->where('ingredient_margin.net_revenue', 100000)
                ->where('ingredient_margin.known_ingredient_cost', 2000)
                ->where('ingredient_margin.gross_margin', null)
                ->where('ingredient_margin.incomplete_orders', 2));
    }

    public function test_prepared_orders_require_proof_that_every_item_had_a_recipe(): void
    {
        $branch = Branch::factory()->create();
        $owner = User::factory()->owner()->create();
        $ingredient = Ingredient::factory()->create();
        $day = CarbonImmutable::parse('2026-12-10 10:00', 'Asia/Jakarta');
        $this->receipt($owner, $branch, $ingredient, 4000, 4, $day->subDay());

        $legacy = Order::factory()->paid()->for($branch)->create([
            'status' => OrderStatus::Completed,
            'created_at' => $day->utc(),
        ]);
        $this->movement($owner, $legacy, $ingredient, -2, $day, StockMovementType::Consumption);

        $partialCoverage = Order::factory()->voided()->for($branch)->create([
            'complete_recipe_coverage' => false,
            'created_at' => $day->utc(),
        ]);
        $this->movement($owner, $partialCoverage, $ingredient, -2, $day, StockMovementType::Consumption);
        $this->movement($owner, $partialCoverage, $ingredient, 2, $day->addMinute(), StockMovementType::ConsumptionReversal);

        $voidedAfterPreparation = Order::factory()->voided()->for($branch)->create(['created_at' => $day->utc()]);
        $voidedAfterPreparation->statusEvents()->create([
            'from_status' => OrderStatus::Ready,
            'to_status' => OrderStatus::Cancelled,
            'actor_id' => $owner->id,
        ]);
        Order::factory()->voided()->for($branch)->create(['created_at' => $day->utc()]);

        $this->actingAs($owner)
            ->get("/admin/reports/sales?from=2026-12-10&to=2026-12-10&branch={$branch->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('ingredient_margin.order_count', 4)
                ->where('ingredient_margin.known_ingredient_cost', 2000)
                ->where('ingredient_margin.incomplete_orders', 3)
                ->where('ingredient_margin.gross_margin', null));
    }

    private function receipt(
        User $actor,
        Branch $branch,
        Ingredient $ingredient,
        int $price,
        int $baseQuantity,
        CarbonImmutable $recordedAt,
        ?CarbonImmutable $receivedDate = null,
    ): void {
        $purchase = Purchase::factory()->for($branch)->create([
            'total' => $price,
            'received_at' => ($receivedDate ?? $recordedAt)->toDateString(),
            'created_at' => $recordedAt->utc(),
        ]);
        PurchaseItem::factory()->for($purchase)->for($ingredient)->create([
            'unit_id' => Unit::factory(),
            'quantity' => 1,
            'unit_price' => $price,
            'line_total' => $price,
        ]);
        StockMovement::query()->forceCreate([
            'branch_id' => $branch->id,
            'ingredient_id' => $ingredient->id,
            'unit_id' => $ingredient->base_unit_id,
            'quantity' => $baseQuantity,
            'type' => StockMovementType::Receipt,
            'reason' => 'Penerimaan fixture.',
            'reference_type' => Purchase::class,
            'reference_id' => $purchase->id,
            'actor_id' => $actor->id,
            'created_at' => $recordedAt->utc(),
        ]);
    }

    private function movement(
        User $actor,
        Order $order,
        Ingredient $ingredient,
        int $quantity,
        CarbonImmutable $at,
        StockMovementType $type,
    ): void {
        StockMovement::query()->forceCreate([
            'branch_id' => $order->branch_id,
            'ingredient_id' => $ingredient->id,
            'unit_id' => $ingredient->base_unit_id,
            'quantity' => $quantity,
            'type' => $type,
            'reason' => 'Konsumsi fixture.',
            'reference_type' => Order::class,
            'reference_id' => $order->id,
            'actor_id' => $actor->id,
            'created_at' => $at->utc(),
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\UnitConversion;
use App\Modules\Purchasing\Actions\RecordPurchase;
use App\Modules\Purchasing\Data\RecordPurchaseData;
use App\Modules\Purchasing\Models\Purchase;
use App\Modules\Purchasing\Models\PurchaseItem;
use App\Modules\Purchasing\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierPriceHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_filters_original_prices_and_uses_the_conversion_recorded_on_receipt(): void
    {
        $owner = User::factory()->owner()->create();
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $grams = Unit::factory()->create(['code' => 'g']);
        $packs = Unit::factory()->create(['code' => 'pack']);
        $ingredient = Ingredient::factory()->for($grams, 'baseUnit')->create();
        $conversion = UnitConversion::factory()->create([
            'from_unit_id' => $packs->id,
            'from_quantity' => 1,
            'to_unit_id' => $grams->id,
            'to_quantity' => 300,
        ]);

        $purchase = app(RecordPurchase::class)($owner, new RecordPurchaseData(
            branchId: $branch->id,
            supplierId: $supplier->id,
            receivedAt: '2026-12-12',
            reference: 'Nota uji',
            idempotencyKey: 'price-history-proof',
            items: [[
                'ingredient_id' => $ingredient->id,
                'unit_id' => $packs->id,
                'quantity' => 1,
                'unit_price' => 10000,
            ]],
        ));

        $conversion->update(['to_quantity' => 1000]);
        $supplier->update(['is_active' => false]);

        $legacy = Purchase::factory()->for($supplier)->for($branch)->create(['received_at' => '2026-12-11']);
        PurchaseItem::factory()->for($legacy)->for($ingredient)->for($grams)->create(['unit_price' => 55, 'line_total' => 55]);

        $otherPurchase = Purchase::factory()->for($supplier)->for($other)->create(['received_at' => '2026-12-12']);
        PurchaseItem::factory()->for($otherPurchase)->for($ingredient)->create();

        $url = "/admin/purchases/prices?branch={$branch->id}&supplier={$supplier->id}&ingredient={$ingredient->id}&from=2026-12-11&to=2026-12-12";
        $this->actingAs($owner)->get($url)->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/purchases/Prices')
                ->has('prices.data', 2)
                ->where('prices.data.0.purchase_id', $purchase->id)
                ->where('prices.data.0.received_at', '2026-12-12')
                ->where('prices.data.0.unit_price', 10000)
                ->where('prices.data.0.purchase_unit', 'pack')
                ->where('prices.data.0.base_unit_price', '33.333333')
                ->where('prices.data.0.base_unit', 'g')
                ->where('prices.data.1.purchase_id', $legacy->id)
                ->where('prices.data.1.base_unit_price', null)
                ->where('suppliers.0.is_active', false));

        $cashier = User::factory()->cashier()->for($branch)->create();
        $this->actingAs($cashier)->get($url)->assertForbidden();
    }

    public function test_owner_cannot_submit_a_reversed_period(): void
    {
        $this->actingAs(User::factory()->owner()->create())
            ->getJson('/admin/purchases/prices?from=2026-12-12&to=2026-12-11')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }
}

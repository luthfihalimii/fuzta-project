<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\UnitConversion;
use App\Modules\Purchasing\Enums\PurchaseOrderStatus;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $owner;

    private Supplier $supplier;

    private Ingredient $ingredient;

    private Unit $case;

    private UnitConversion $conversion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
        $this->owner = User::factory()->owner()->create();
        $this->supplier = Supplier::factory()->create();
        $this->ingredient = Ingredient::factory()->create();
        $this->case = Unit::factory()->create();
        $this->conversion = UnitConversion::factory()->create([
            'from_unit_id' => $this->case->id,
            'to_unit_id' => $this->ingredient->base_unit_id,
            'from_quantity' => 1,
            'to_quantity' => 6,
        ]);
    }

    public function test_owner_approves_their_own_draft_then_receives_in_parts_with_idempotent_retries(): void
    {
        $body = $this->draftBody();
        $order = $this->createDraft($body);
        $url = "/admin/purchase-orders/{$order->id}";

        $this->post('/admin/purchase-orders', $body)->assertRedirect($url);
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page
            ->component('admin/purchases/orders/Show')->where('order.can_approve', true));

        $this->postJson("{$url}/receive", $this->receiptBody($order, 1))->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertDatabaseCount('stock_movements', 0);
        $this->post("{$url}/approve")->assertRedirect();
        $this->post("{$url}/approve")->assertRedirect();
        $this->assertSame(PurchaseOrderStatus::Approved, $order->refresh()->status);
        $this->assertDatabaseCount('stock_movements', 0);

        $first = $this->receiptBody($order, 1);
        $this->post("{$url}/receive", $first)->assertRedirect();
        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $order->refresh()->status);
        $this->assertDatabaseHas('stock_balances', ['branch_id' => $this->branch->id, 'ingredient_id' => $this->ingredient->id, 'quantity' => 6]);
        $this->postJson("{$url}/receive", $this->receiptBody($order, 3))->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');

        $second = $this->receiptBody($order, 2);
        $this->post("{$url}/receive", $second)->assertRedirect();
        // Retries must return the original receipts even when the PO is now fully received.
        $this->post("{$url}/receive", $first)->assertRedirect();
        $this->post("{$url}/receive", [...$second, 'idempotency_key' => strtoupper($second['idempotency_key'])])->assertRedirect();

        $this->assertSame(PurchaseOrderStatus::Received, $order->refresh()->status);
        $this->assertSame(3, $order->items()->sole()->received_quantity);
        $this->assertSame(2, $order->receipts()->count());
        $this->assertDatabaseCount('purchases', 2);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('stock_balances', ['branch_id' => $this->branch->id, 'ingredient_id' => $this->ingredient->id, 'quantity' => 18]);
        $this->assertDatabaseHas('purchase_items', ['quantity' => 2, 'unit_price' => 12500, 'line_total' => 25000]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'purchase_order.approved', 'target_id' => $order->id, 'actor_id' => $this->owner->id]);
        $this->postJson("{$url}/cancel", ['reason' => 'Pembatalan'])->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_cancelling_the_remainder_preserves_existing_receipts_and_stock(): void
    {
        $order = $this->createDraft();
        $url = "/admin/purchase-orders/{$order->id}";
        $this->post("{$url}/approve")->assertRedirect();

        $receipt = $this->receiptBody($order, 1);
        $this->post("{$url}/receive", $receipt)->assertRedirect();
        $this->post("{$url}/cancel", ['reason' => 'Pemasok kehabisan stok'])->assertRedirect();
        $this->postJson("{$url}/receive", $this->receiptBody($order, 1))->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->post("{$url}/receive", $receipt)->assertRedirect();

        $this->assertSame(PurchaseOrderStatus::Cancelled, $order->refresh()->status);
        $this->assertSame(1, $order->items()->sole()->received_quantity);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'purchase_order.cancelled', 'target_id' => $order->id, 'reason' => 'Pemasok kehabisan stok']);
    }

    public function test_reusing_a_po_key_with_changed_payload_fails_without_changing_records(): void
    {
        $body = $this->draftBody();
        $order = $this->createDraft($body);
        $url = "/admin/purchase-orders/{$order->id}";

        $this->postJson('/admin/purchase-orders', [...$body, 'supplier_id' => Supplier::factory()->create()->id])
            ->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->postJson('/admin/purchase-orders', [
            ...$body,
            'items' => [[...$body['items'][0], 'unit_price' => 14000]],
        ])->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->post('/admin/purchase-orders', $body)->assertRedirect($url);

        $this->post("{$url}/approve")->assertRedirect();
        $receipt = [...$this->receiptBody($order, 1), 'reference' => 'NOTA-100'];
        $this->post("{$url}/receive", $receipt)->assertRedirect();
        $this->post("{$url}/cancel", ['reason' => 'Sisa batal'])->assertRedirect();

        foreach ([
            [...$receipt, 'reference' => 'NOTA-200'],
            [...$receipt, 'received_at' => now('Asia/Jakarta')->subDay()->toDateString()],
            [...$receipt, 'items' => [[...$receipt['items'][0], 'quantity' => 2]]],
        ] as $changed) {
            $this->postJson("{$url}/receive", $changed)
                ->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        }

        $this->post("{$url}/receive", $receipt)->assertRedirect();
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_receipt_rejects_foreign_line_and_changed_conversion(): void
    {
        $order = $this->createDraft();
        $otherOrder = $this->createDraft($this->draftBody(Branch::factory()->create()->id, Supplier::factory()->create()->id));
        $url = "/admin/purchase-orders/{$order->id}";
        $this->post("{$url}/approve")->assertRedirect();

        $this->postJson("{$url}/receive", $this->receiptBody($otherOrder, 1))->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');
        $this->conversion->update(['to_quantity' => 12]);
        $this->postJson("{$url}/receive", $this->receiptBody($order, 1))->assertUnprocessable();

        $this->assertSame(PurchaseOrderStatus::Approved, $order->refresh()->status);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_branch_staff_cannot_view_or_change_purchase_orders(): void
    {
        $order = $this->createDraft();
        $cashier = User::factory()->cashier()->for(Branch::factory())->create();
        $this->actingAs($cashier);
        $url = "/admin/purchase-orders/{$order->id}";

        $this->get('/admin/purchase-orders')->assertForbidden();
        $this->get($url)->assertForbidden();
        $this->post('/admin/purchase-orders', $this->draftBody())->assertForbidden();
        $this->post("{$url}/approve")->assertForbidden();
        $this->post("{$url}/receive", $this->receiptBody($order, 1))->assertForbidden();
        $this->post("{$url}/cancel", ['reason' => 'Pembatalan'])->assertForbidden();
        $this->assertSame(PurchaseOrderStatus::Draft, $order->refresh()->status);
    }

    private function createDraft(?array $body = null): PurchaseOrder
    {
        $body ??= $this->draftBody();
        $response = $this->actingAs($this->owner)->post('/admin/purchase-orders', $body)->assertRedirect()->assertSessionHasNoErrors();
        $order = PurchaseOrder::query()->where('idempotency_key', $body['idempotency_key'])->sole();
        $response->assertRedirect("/admin/purchase-orders/{$order->id}");

        return $order;
    }

    private function draftBody(?int $branchId = null, ?int $supplierId = null): array
    {
        return [
            'branch_id' => $branchId ?? $this->branch->id,
            'supplier_id' => $supplierId ?? $this->supplier->id,
            'idempotency_key' => (string) Str::uuid(),
            'items' => [[
                'ingredient_id' => $this->ingredient->id,
                'unit_id' => $this->case->id,
                'quantity' => 3,
                'unit_price' => 12500,
            ]],
        ];
    }

    private function receiptBody(PurchaseOrder $order, int $quantity): array
    {
        return [
            'received_at' => now('Asia/Jakarta')->toDateString(),
            'idempotency_key' => (string) Str::uuid(),
            'items' => [[
                'purchase_order_item_id' => $order->items()->sole()->id,
                'quantity' => $quantity,
            ]],
        ];
    }
}

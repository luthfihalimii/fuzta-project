<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Approvals\Models\Approval;
use App\Modules\Branches\Models\Branch;
use App\Modules\Inventory\Actions\RecordStockMovement;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Ingredient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejecting_owner_request_is_final_and_does_not_touch_ledger(): void
    {
        $owner = User::factory()->owner()->create();
        $branch = Branch::factory()->create();
        $ingredient = Ingredient::factory()->create();
        $cashier = User::factory()->cashier()->for($branch)->create();
        $payload = [
            'idempotency_key' => (string) Str::uuid(),
            'branch_id' => $branch->id,
            'ingredient_id' => $ingredient->id,
            'type' => 'adjustment',
            'quantity' => 25,
            'reason' => 'Koreksi stok',
        ];

        $this->actingAs($owner)->post('/admin/stock/movements', $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/admin/stock/movements', $payload + ['unexpected' => true])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson('/admin/stock/movements', array_replace($payload, ['quantity' => 26]))
            ->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');

        $approval = Approval::sole();
        $this->get('/admin/approvals')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/approvals/Index')
            ->where('approvals.data.0.status', 'pending')
            ->where('approvals.data.0.details.quantity', 25)
            ->missing('approvals.data.0.idempotency_key'));

        $this->actingAs($cashier)->get('/admin/approvals')->assertForbidden();
        $this->post("/admin/approvals/{$approval->id}/approve")->assertForbidden();

        $this->actingAs($owner)->postJson("/admin/approvals/{$approval->id}/reject")
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->post("/admin/approvals/{$approval->id}/reject", ['reason' => 'Data belum sesuai'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson("/admin/approvals/{$approval->id}/approve")
            ->assertUnprocessable()->assertJsonValidationErrors('approval');

        $this->assertDatabaseEmpty('stock_movements');
        $this->assertDatabaseEmpty('stock_balances');
        $this->assertDatabaseHas('approvals', [
            'id' => $approval->id,
            'decided_by' => $owner->id,
            'status' => 'rejected',
            'decision_reason' => 'Data belum sesuai',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'approval.rejected', 'actor_id' => $owner->id]);
    }

    public function test_stale_balance_leaves_approval_pending_when_adjustment_cannot_be_applied(): void
    {
        $owner = User::factory()->owner()->create();
        $branch = Branch::factory()->create();
        $ingredient = Ingredient::factory()->create();

        app(RecordStockMovement::class)($owner, $branch->id, $ingredient->id, 100, StockMovementType::Opening, 'Saldo uji');
        $this->actingAs($owner)->post('/admin/stock/movements', [
            'idempotency_key' => (string) Str::uuid(),
            'branch_id' => $branch->id,
            'ingredient_id' => $ingredient->id,
            'type' => 'adjustment',
            'quantity' => -90,
            'reason' => 'Koreksi uji',
        ])->assertRedirect()->assertSessionHasNoErrors();

        app(RecordStockMovement::class)($owner, $branch->id, $ingredient->id, -50, StockMovementType::Waste, 'Terbuang');
        $approval = Approval::sole();
        $this->postJson("/admin/approvals/{$approval->id}/approve")->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('stock_balances', ['branch_id' => $branch->id, 'quantity' => 50]);
        $this->assertSame(Approval::PENDING, $approval->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'approval.approved']);
    }
}

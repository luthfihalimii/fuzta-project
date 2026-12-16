<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Models\Order;
use App\Modules\Shifts\Models\CashierShift;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BranchScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_special_schedule_and_closure_follow_wib_and_are_scoped_to_branch(): void
    {
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();
        $owner = User::factory()->owner()->create();
        $cashier = User::factory()->cashier()->for($branch)->create();
        $url = "/admin/branches/{$branch->id}/schedule";

        $this->travelTo(CarbonImmutable::parse('2026-12-17 07:00', 'Asia/Jakarta'));
        $this->actingAs($cashier)->putJson($url, ['date' => '2026-12-17', 'is_closed' => true])->assertForbidden();
        $this->actingAs($owner)->putJson($url, [
            'date' => '2026-12-17', 'is_closed' => false, 'opens_at' => '19:00', 'closes_at' => '04:00',
        ])->assertJsonValidationErrors('closes_at');
        $this->put($url, [
            'date' => '2026-12-17', 'is_closed' => false, 'opens_at' => '07:00', 'closes_at' => '10:30',
        ])->assertRedirect();

        $this->assertSame(true, $this->branchStatus($branch)['is_open']);
        $this->assertSame('07:00', $this->branchStatus($branch)['opens_at']);
        $this->assertSame(false, $this->branchStatus($other)['is_open']);

        $this->travelTo(CarbonImmutable::parse('2026-12-17 03:30', 'UTC'));
        $this->assertSame(false, $this->branchStatus($branch)['is_open']);
        $this->assertSame(true, $this->branchStatus($other)['is_open']);

        $this->put($url, ['date' => '2026-12-17', 'is_closed' => true])->assertRedirect();
        $this->assertDatabaseCount('branch_schedules', 1);
        $this->assertSame(true, $this->branchStatus($branch)['is_closed_all_day']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'branch.schedule_saved', 'branch_id' => $branch->id]);

        $schedule = $branch->schedules()->sole();
        $this->delete("/admin/branches/{$other->id}/schedule/{$schedule->id}")->assertNotFound();
        $this->delete("/admin/branches/{$branch->id}/schedule/{$schedule->id}")->assertRedirect();
        $this->assertSame(true, $this->branchStatus($branch)['is_open']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'branch.schedule_removed', 'branch_id' => $branch->id, 'target_id' => $schedule->id]);

        $this->put($url, ['date' => '2026-12-17', 'is_closed' => true])->assertRedirect();
        $this->travelTo(CarbonImmutable::parse('2026-12-18 03:30', 'UTC'));
        $this->assertSame(true, $this->branchStatus($branch)['is_open']);
    }

    public function test_closed_branch_blocks_new_orders_but_allows_replay_and_payment(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00', 'Asia/Jakarta'));
        Http::fake();
        $shift = CashierShift::factory()->open()->create();
        $branch = $shift->branch;
        $product = Product::factory()->for(Category::factory())->create();
        $product->branches()->attach($branch, ['is_available' => true]);
        $items = [['product_id' => $product->id, 'quantity' => 1]];
        $pos = ['channel' => 'takeaway', 'items' => $items, 'idempotency_key' => 'pos-existing'];
        $web = ['branch_id' => $branch->id, 'fulfillment' => 'pickup', 'customer_name' => 'Tes', 'customer_phone' => '081234567890', 'items' => $items];

        $this->actingAs($shift->user)->postJson('/pos/orders', $pos)->assertCreated();
        $branch->schedules()->create(['date' => '2026-12-17', 'is_closed' => true]);

        $this->actingAs($shift->user)->get('/pos')->assertInertia(fn ($page) => $page
            ->where('branch_schedule.is_open', false)
            ->where('can_create_orders', false));

        $this->postJson('/pos/orders', $pos)->assertOk();
        $this->postJson('/pos/orders', [...$pos, 'idempotency_key' => 'pos-new'])
            ->assertUnprocessable()->assertJsonValidationErrors('branch_id');
        $this->postJson('/api/v1/checkout/quote', $web)
            ->assertUnprocessable()->assertJsonValidationErrors('branch_id');
        $this->postJson('/api/v1/orders', $web, ['Idempotency-Key' => 'customer-new'])
            ->assertUnprocessable()->assertJsonValidationErrors('branch_id');

        $order = Order::query()->sole();
        $this->post("/orders/{$order->id}/pay", ['method' => 'cash', 'cash_received' => $order->total])->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'payment_status' => 'paid']);
        $this->assertSame(1, Order::count());
        Http::assertNothingSent();
    }

    private function branchStatus(Branch $branch): array
    {
        return collect($this->getJson('/api/v1/branches')->assertOk()->json('branches'))->firstWhere('id', $branch->id);
    }
}

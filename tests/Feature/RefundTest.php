<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Enums\PaymentEventType;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Shifts\Models\CashierShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_owner_records_partial_refunds_and_cannot_exceed_payment(): void
    {
        $order = Order::factory()->paid()->create(['total' => 100000]);
        $shift = CashierShift::factory()->closed()->create();
        $order->payment->update(['shift_id' => $shift->id]);
        $cashier = User::factory()->cashier()->for($order->branch)->create();
        $owner = User::factory()->owner()->create();
        $url = "/admin/orders/{$order->id}/refunds";
        $partial = ['amount' => 30000, 'reference' => 'DANA-001', 'reason' => 'Satu produk ditolak'];

        $this->actingAs($cashier)->postJson($url, $partial)->assertForbidden();
        $this->actingAs($owner)->postJson($url, $partial)->assertCreated();
        $this->postJson($url, $partial)->assertOk();
        $this->assertSame(OrderStatus::Queued, $order->fresh()->status);
        $this->postJson($url, ['amount' => 40000] + $partial)->assertConflict();
        $this->postJson($url, ['amount' => 80000, 'reference' => 'DANA-002'] + $partial)
            ->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->postJson($url, ['amount' => 70000, 'reference' => 'DANA-002'] + $partial)->assertCreated();

        $this->assertDatabaseCount('refunds', 2);
        $this->assertSame(PaymentStatus::Paid, $order->payment->fresh()->status);
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame($shift->getRawOriginal('closed_at'), $shift->fresh()->getRawOriginal('closed_at'));
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $owner->id, 'action' => 'payment.refund_recorded']);
    }

    public function test_owner_can_record_refund_against_late_online_payment(): void
    {
        $order = Order::factory()->paid()->create(['total' => 50000]);
        $payment = $order->payment;
        $payment->update(['provider' => 'doku', 'status' => PaymentStatus::Voided]);
        $payload = ['amount' => 50000, 'reference' => 'DOKU-001', 'reason' => 'Pembayaran terlambat'];
        $url = "/admin/orders/{$order->id}/refunds";

        $this->actingAs(User::factory()->owner()->create())
            ->postJson($url, $payload)->assertUnprocessable();

        $payment->events()->create(['type' => PaymentEventType::LatePaid, 'amount' => 50000]);
        $this->postJson($url, $payload)->assertCreated();

        $this->assertDatabaseHas('refunds', ['payment_id' => $payment->id, 'amount' => 50000]);
        $this->assertSame(PaymentStatus::Voided, $payment->fresh()->status);
    }
}

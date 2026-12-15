<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Models\Refund;
use App\Modules\Shifts\Models\CashierShift;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_list_and_open_shift_detail(): void
    {
        $shift = CashierShift::factory()->closed()->create();
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->get('/admin/shifts')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/shifts/Index')
                ->has('shifts.data', 1));

        $this->actingAs($owner)->get("/admin/shifts/{$shift->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/shifts/Show')
                ->where('shift.id', $shift->id));
    }

    public function test_cashier_and_kitchen_cannot_view_reports(): void
    {
        $cashier = User::factory()->cashier()->for(Branch::factory())->create();
        $kitchen = User::factory()->kitchen()->for(Branch::factory())->create();

        $this->actingAs($cashier)->get('/admin/shifts')->assertForbidden();
        $this->actingAs($kitchen)->get('/admin/shifts')->assertForbidden();
    }

    public function test_filters_by_branch_and_date(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $old = CashierShift::factory()->closed()->create(['branch_id' => $branchA->id]);
        $old->forceFill(['opened_at' => CarbonImmutable::now('Asia/Jakarta')->subDays(3)->utc()])->save();
        $today = CashierShift::factory()->closed()->create(['branch_id' => $branchA->id]);
        CashierShift::factory()->closed()->create(['branch_id' => $branchB->id]);
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->get("/admin/shifts?branch={$branchA->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('shifts.data', 2));

        $this->actingAs($owner)->get("/admin/shifts?branch={$branchA->id}&from={$today->opened_at->setTimezone('Asia/Jakarta')->toDateString()}&to={$today->opened_at->setTimezone('Asia/Jakarta')->toDateString()}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('shifts.data', 1));
    }

    public function test_performance_groups_shift_metrics_by_cashier_and_payment_branch(): void
    {
        $branch = Branch::factory()->create();
        $creator = User::factory()->cashier()->for($branch)->create();
        $payer = User::factory()->cashier()->for($branch)->create();
        $owner = User::factory()->owner()->create();
        $start = CarbonImmutable::parse('2026-12-15 01:00', 'Asia/Jakarta')->utc();

        $creatorShift = CashierShift::factory()->closed()->for($branch)->for($creator, 'user')->create([
            'opened_at' => $start,
            'closed_at' => $start->addHour(),
        ]);
        $payerShifts = CashierShift::factory()->for($branch)->for($payer, 'user');
        $paymentShift = $payerShifts->closed()->create([
            'scheduled_start_at' => $start,
            'scheduled_end_at' => $start->addHours(2),
            'opened_at' => $start,
            'closed_at' => $start->addHours(2),
            'variance' => -2000,
        ]);
        $payerShifts->closed()->create([
            'scheduled_start_at' => $start->addHours(5),
            'scheduled_end_at' => $start->addHours(6),
            'opened_at' => $start->addHours(5),
            'closed_at' => $start->addHours(6),
            'variance' => 3000,
        ]);
        $payerShifts->autoClosed()->create([
            'scheduled_start_at' => $start->addHours(8),
            'scheduled_end_at' => $start->addHours(9),
            'opened_at' => $start->addHours(8),
            'closed_at' => $start->addHours(9),
        ]);
        $payerShifts->closed()->create([
            'scheduled_start_at' => $start->subDays(2),
            'scheduled_end_at' => $start->subDays(2)->addHour(),
            'opened_at' => $start->subDays(2),
            'closed_at' => $start->subDays(2)->addHour(),
            'variance' => 15000,
        ]);
        CashierShift::factory()->closed()->create([
            'opened_at' => $start,
            'closed_at' => $start->addHour(),
            'variance' => 50000,
        ]);

        $order = Order::factory()->paid()->create([
            'branch_id' => $branch->id,
            'shift_id' => $creatorShift->id,
            'total' => 50000,
        ]);
        $order->payment->forceFill([
            'shift_id' => $paymentShift->id,
            'method' => 'cash',
            'amount' => 50000,
        ])->save();

        foreach ([
            'before-close' => [2500, $start->addMinutes(90)],
            'at-close' => [1000, $start->addHours(2)],
            'after-close' => [4000, $start->addDay()],
        ] as $reference => [$amount, $refundedAt]) {
            Refund::query()->create([
                'payment_id' => $order->payment->id,
                'actor_id' => $owner->id,
                'amount' => $amount,
                'reference' => $reference,
                'reason' => 'Refund disetujui owner.',
                'refunded_at' => $refundedAt,
            ]);
        }

        $report = "/admin/shifts?view=performance&branch={$branch->id}&from=2026-12-15&to=2026-12-15";

        $this->actingAs($owner)->get("$report&user={$payer->id}&status=open")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('view', 'performance')
                ->has('performance', 1)
                ->where('performance.0.branch_id', $branch->id)
                ->where('performance.0.user_id', $payer->id)
                ->where('performance.0.shift_count', 3)
                ->where('performance.0.paid_transaction_count', 1)
                ->where('performance.0.variance_shift_count', 2)
                ->where('performance.0.cash_over_total', 3000)
                ->where('performance.0.cash_short_total', 2000)
                ->where('performance.0.unreconciled_count', 1)
                ->where('performance.0.post_close_refund_total', 4000));

        $this->actingAs($owner)->get("$report&user={$creator->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('performance', 1)
                ->where('performance.0.paid_transaction_count', 0)
                ->where('performance.0.post_close_refund_total', 0));

        $this->actingAs($payer)->get($report)->assertForbidden();
    }

    public function test_performance_rejects_an_invalid_date_range(): void
    {
        $this->actingAs(User::factory()->owner()->create())
            ->getJson('/admin/shifts?view=performance&from=2026-12-15&to=2026-12-14')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_order_count_uses_creator_shift_and_cash_uses_payer_shift(): void
    {
        $shiftA = CashierShift::factory()->open()->create();
        $shiftB = CashierShift::factory()->open()->create();
        $order = Order::factory()->paid()->create([
            'branch_id' => $shiftA->branch_id,
            'shift_id' => $shiftA->id,
            'total' => 50000,
        ]);
        $order->payment->forceFill([
            'shift_id' => $shiftB->id, 'method' => 'cash', 'amount' => 50000,
        ])->save();
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->get("/admin/shifts/{$shiftA->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('summary.order_count', 1));

        $this->actingAs($owner)->get("/admin/shifts/{$shiftB->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.order_count', 0)
                ->where('totals.cash_sales_total', 50000));
    }
}

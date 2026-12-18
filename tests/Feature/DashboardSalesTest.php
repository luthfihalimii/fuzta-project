<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DashboardSalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_follow_jakarta_days_and_selected_branch(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-25 18:00:00', 'UTC'));
        $branch = Branch::factory()->create();
        $paid = Order::factory()->paid()->for($branch)->create(['total' => 120000]);
        OrderItem::factory()->for($paid)->create(['product_name' => 'Margherita', 'quantity' => 3]);
        OrderItem::factory()->for($paid)->create(['product_name' => 'Air', 'quantity' => 1]);
        Order::factory()->paid()->for($branch)->create(['total' => 50000, 'created_at' => now()->subMinutes(61)]);
        Order::factory()->paid()->for(Branch::factory())->create(['total' => 70000]);
        $unpaid = Order::factory()->unpaid()->for($branch)->create();
        OrderItem::factory()->for($unpaid)->create(['quantity' => 10]);
        Order::factory()->voided()->for($branch)->create();

        $this->actingAs(User::factory()->owner()->create())->get('/admin')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('trend.29.gross_sales', 190000)
                ->where('trend.29.order_count', 2));
        $this->get('/admin?branch='.$branch->id)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('trend', 30)
                ->where('trend.27.gross_sales', 0)
                ->where('trend.28.gross_sales', 50000)
                ->where('trend.29.date', '2026-10-26')
                ->where('trend.29.gross_sales', 120000)
                ->where('trend.29.order_count', 1)
                ->where('top_product.product_name', 'Margherita')
                ->where('top_product.quantity', 3));
    }

    public function test_empty_sales_invalid_filter_and_role_guard(): void
    {
        $this->actingAs(User::factory()->owner()->create())->get('/admin')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('top_product', null)
                ->where('trend.29.order_count', 0));
        $this->get('/admin?branch=-1')->assertSessionHasErrors('branch');
        $this->actingAs(User::factory()->cashier()->for(Branch::factory())->create())
            ->get('/admin')->assertForbidden();
    }
}

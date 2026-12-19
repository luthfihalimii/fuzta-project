<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Ordering\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardAiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ai.enabled' => true, 'services.ai.key' => bin2hex(random_bytes(32))]);
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->owner()->create());
    }

    public function test_disabled_and_unauthorized_requests_never_reach_python(): void
    {
        $data = ['mode' => 'chat', 'message' => 'Berapa cabang?'];
        config(['services.ai.enabled' => false]);
        $this->postJson('/admin/ai', $data)->assertNotFound();
        config(['services.ai.enabled' => true]);
        $this->postJson('/admin/ai', $data + ['role' => 'admin'])->assertUnprocessable();
        $this->postJson('/admin/ai', ['mode' => 'forecast'])->assertUnprocessable();
        $this->actingAs(User::factory()->cashier()->for(Branch::factory())->create())
            ->postJson('/admin/ai', $data)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_only_selected_branch_paid_sales_through_yesterday_are_sent(): void
    {
        $today = CarbonImmutable::parse('2026-12-31 00:15', 'Asia/Jakarta');
        $this->travelTo($today);
        $branch = Branch::factory()->create();
        config(['services.ai.branches.Karah' => $branch->code]);
        $data = ['mode' => 'forecast', 'branch' => $branch->id];
        $this->postJson('/admin/ai', $data)->assertUnprocessable();
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[] = ['date' => $today->addDays($i)->toDateString(), 'idr' => 125000];
        }
        Http::fake(['*/forecast' => Http::sequence()->push(['days' => $days])->push(['days' => array_reverse($days)])]);
        $yesterday = ['created_at' => $today->subMinutes(30)->utc(), 'total' => 83000];
        Order::factory()->paid()->for($branch)->create(['created_at' => $today->subDays(30)->utc(), 'total' => 45000]);
        Order::factory()->paid()->for($branch)->create($yesterday);
        Order::factory()->unpaid()->for($branch)->create($yesterday);
        Order::factory()->paid()->for($branch)->create($yesterday + ['status' => 'cancelled']);
        Order::factory()->paid()->for(Branch::factory())->create($yesterday);
        Order::factory()->paid()->for($branch)->create(['total' => 30000]);
        $this->postJson('/admin/ai', $data)->assertOk()->assertJsonPath('days', $days);
        $this->postJson('/admin/ai', $data)->assertStatus(503);
        Http::assertSent(fn ($request) => $request->hasHeader('X-API-Key', config('services.ai.key'))
            && $request->data() === ['outlet' => 'Pizza Fuzta Karah', 'through' => '2026-12-30',
                'sales' => [45000, ...array_fill(0, 28, 0), 83000]]);
    }

    public function test_sales_answer_uses_local_report_without_a_provider(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-18 17:15', 'UTC'));
        Order::factory()->paid()->create(['total' => 123456]);
        Order::factory()->paid()->create(['total' => 10000, 'created_at' => now()->subHour()]);
        $this->postJson('/admin/ai', ['mode' => 'chat', 'message' => 'Berapa omzet hari ini?'])
            ->assertJsonPath('answer', 'Omzet semua cabang hari ini (WIB) Rp 123.456 dari 1 pesanan.');
        $this->postJson('/admin/ai', ['mode' => 'chat', 'message' => 'Omzet bulan ini'])
            ->assertJsonPath('answer', 'Omzet semua cabang bulan ini (WIB) Rp 133.456 dari 2 pesanan.');
        Http::assertNothingSent();
    }

    public function test_chat_and_sentiment_only_return_validated_results(): void
    {
        Http::fake([
            '*/chat' => Http::sequence()->push(['success' => true, 'response' => 'Dua cabang', 'history' => ['private']])
                ->push(['success' => false])->pushStatus(500),
            '*/sentiment/predict' => Http::response(['sentiment' => 'positive']),
        ]);
        $data = ['mode' => 'chat', 'message' => 'Berapa cabang?'];
        $this->postJson('/admin/ai', $data)->assertExactJson(['answer' => 'Dua cabang']);
        $this->postJson('/admin/ai', $data)->assertStatus(503);
        $this->postJson('/admin/ai', $data)->assertStatus(503);
        $this->postJson('/admin/ai', ['mode' => 'sentiment', 'message' => 'Enak'])
            ->assertExactJson(['answer' => 'Positif']);
        Http::assertSent(fn ($request) => $request->data() === ['text' => 'Enak'] && ! $request->hasHeader('X-API-Key'));
    }
}

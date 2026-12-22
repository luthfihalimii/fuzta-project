<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Actions\ConsumeOrderIngredients;
use App\Modules\Inventory\Actions\CreateStockTransfer;
use App\Modules\Inventory\Actions\DispatchStockTransfer;
use App\Modules\Inventory\Actions\LotLedger;
use App\Modules\Inventory\Actions\ReceiveStockTransfer;
use App\Modules\Inventory\Actions\ReserveOrderIngredients;
use App\Modules\Inventory\Actions\ReverseOrderConsumption;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Purchasing\Actions\RecordPurchase;
use App\Modules\Purchasing\Data\RecordPurchaseData;
use App\Modules\Purchasing\Models\Purchase;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Reporting\Models\FinanceEntry;
use App\Modules\Shifts\Models\CashierShift;
use App\Modules\Shifts\Models\CashMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class OperationsFinanceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $owner;

    private Ingredient $flour;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->owner()->create();
        $this->branch = Branch::factory()->create();
        $this->flour = Ingredient::factory()->create();
        $this->today = now('Asia/Jakarta')->toDateString();
        $this->actingAs($this->owner);
    }

    private function receive(string $code, int $days): Purchase
    {
        return app(RecordPurchase::class)($this->owner, new RecordPurchaseData(
            $this->branch->id, Supplier::factory()->create()->id, $this->today, null, $code, [
                ['ingredient_id' => $this->flour->id, 'quantity' => 10, 'unit_id' => $this->flour->base_unit_id, 'unit_price' => 100,
                    'batch_code' => $code, 'expires_on' => now('Asia/Jakarta')->addDays($days)->toDateString()],
            ]));
    }

    public function test_production_fefo_and_menu_cost_keep_recipe_snapshot(): void
    {
        $this->receive('A', 10);
        $this->receive('B', 3);
        $id = $this->branch->id;
        $dough = Ingredient::factory()->create();
        $data = ['branch_id' => $id, 'ingredient_id' => $dough->id, 'output_quantity' => 4, 'waste' => 1, 'batch_code' => 'D1',
            'expires_on' => $this->today, 'inputs' => [['ingredient_id' => $this->flour->id, 'quantity' => 12]]];
        $this->post('/admin/stock/production', $data)->assertSessionHasNoErrors();
        $this->post('/admin/stock/production', $data)->assertSessionHasNoErrors();
        $this->postJson('/admin/stock/production', ['waste' => 2] + $data)->assertJsonValidationErrors('batch_code');
        $this->assertDatabaseCount('production_runs', 1);
        $this->assertDatabaseHas('production_runs', ['cost' => 1200]);
        $this->get('/admin')->assertInertia(fn ($page) => $page->where('overview.0.expiring', 1)->where('overview.0.expired', 0));
        $lots = LotLedger::balances($id, $this->flour->id)->get();
        $this->assertCount(1, $lots);
        $this->assertSame('A', $lots[0]->batch_code);
        $this->assertSame(8, (int) $lots[0]->remaining);
        $this->get('/admin/stock/production?branch='.$id)->assertOk();
        $order = Order::factory()->paid()->for($this->branch)->create();
        $item = OrderItem::factory()->for($order)->create();
        $recipe = Recipe::create(['recipeable_type' => Product::class, 'recipeable_id' => $item->product_id]);
        $line = $recipe->items()->create(['ingredient_id' => $dough->id, 'quantity' => 2]);
        app(ReserveOrderIngredients::class)($order);
        $line->update(['quantity' => 4]);
        app(ConsumeOrderIngredients::class)($order, $this->owner);
        $this->assertDatabaseHas('stock_balances', ['ingredient_id' => $dough->id, 'quantity' => 2]);
        $this->assertDatabaseHas('stock_balances', ['ingredient_id' => $this->flour->id, 'quantity' => 8]);
        $this->get('/admin/finance?branch='.$id)->assertInertia(fn ($page) => $page
            ->where('current.menus.0.cost', 600)->where('current.menus.0.margin', 49400)->where('current.profit', 49400));
        app(ReverseOrderConsumption::class)($order, $this->owner, 'Aman dikembalikan');
        $this->assertSame(4, (int) LotLedger::balances($id, $dough->id)->first()->remaining);
        $this->travel(2)->days();
        $this->assertSame(0, StockBalance::where('ingredient_id', $dough->id)->first()->availableQuantity());
    }

    public function test_transfer_preserves_expiry_and_failed_production_rolls_back(): void
    {
        $this->receive('X', 1);
        $other = Branch::factory()->create();
        $id = $this->branch->id;
        $transfer = app(CreateStockTransfer::class)($this->owner, ['origin_branch_id' => $id, 'destination_branch_id' => $other->id,
            'items' => [['ingredient_id' => $this->flour->id, 'quantity' => 4]]]);
        app(DispatchStockTransfer::class)($this->owner, $transfer->id);
        $this->assertCount(0, LotLedger::balances($other->id)->get());
        app(ReceiveStockTransfer::class)($this->owner, $transfer->id, [['item_id' => $transfer->items[0]->id, 'received_quantity' => 4]]);
        $this->assertSame('X', LotLedger::balances($other->id)->first()->batch_code);
        $this->travel(2)->days();
        $this->postJson('/admin/stock/production', ['branch_id' => $id, 'ingredient_id' => Ingredient::factory()->create()->id,
            'output_quantity' => 1, 'waste' => 0, 'batch_code' => 'TEST', 'expires_on' => now('Asia/Jakarta')->toDateString(),
            'inputs' => [['ingredient_id' => $this->flour->id, 'quantity' => 1]]])->assertUnprocessable();
        $this->assertDatabaseCount('production_runs', 0);
        $this->actingAs(User::factory()->kitchen()->for($other)->create())
            ->get('/kitchen/stock?branch='.$id)->assertInertia(fn ($page) => $page
            ->where('branch.id', $other->id)->has('lots', 1)->where('lots.0.remaining', 4)->where('lots.0.batch_code', 'X'));
        $this->assertSame(0, StockBalance::where('branch_id', $other->id)->first()->availableQuantity());
    }

    public function test_drawer_expense_counts_once_and_paid_return_creates_supplier_credit(): void
    {
        $purchase = $this->receive('R', 4);
        $shift = CashierShift::factory()->create(['branch_id' => $this->branch->id]);
        $cash = CashMovement::factory()->create(['cashier_shift_id' => $shift->id, 'direction' => 'out', 'amount' => 80]);
        $base = ['branch_id' => $this->branch->id, 'posted_on' => $this->today];
        $url = '/admin/finance';
        $expense = ['kind' => 'expense', 'reference' => 'E1', 'amount' => 80, 'category' => 'Gas', 'cash_movement_id' => $cash->id] + $base;
        $this->postJson($url, ['amount' => 90] + $expense)->assertJsonValidationErrors('cash_movement_id');
        $this->post($url, $expense)->assertSessionHasNoErrors();
        $this->postJson($url, ['reference' => 'E2'] + $expense)->assertJsonValidationErrors('cash_movement_id');
        $base['purchase_id'] = $purchase->id;
        $this->post($url, ['kind' => 'invoice', 'reference' => 'I', 'due_on' => $this->today] + $base)->assertSessionHasNoErrors();
        $this->post($url, ['kind' => 'payment', 'reference' => 'P', 'amount' => 1000] + $base)->assertSessionHasNoErrors();
        $this->post($url, ['kind' => 'return', 'reference' => 'R', 'purchase_item_id' => $purchase->items[0]->id,
            'quantity' => 1, 'note' => 'Rusak'] + $base)->assertSessionHasNoErrors();
        $this->get($url.'?branch='.$this->branch->id)->assertInertia(fn ($page) => $page->where('current.cash', -1080)->where('bills.0.balance', -100));
        $credit = ['kind' => 'credit', 'reference' => 'C', 'amount' => 100] + $base;
        $this->postJson($url, ['amount' => 101] + $credit)->assertJsonValidationErrors('amount');
        $this->post($url, $credit)->assertSessionHasNoErrors();
        $this->get($url.'?branch='.$this->branch->id)->assertInertia(fn ($page) => $page->where('current.cash', -980)->where('current.profit', -80)->has('bills', 0));
    }

    public function test_partial_payment_return_debt_private_evidence_cash_profit_and_excel(): void
    {
        Storage::fake('local');
        $purchase = $this->receive('F', 4);
        $id = $this->branch->id;
        $base = ['branch_id' => $id, 'purchase_id' => $purchase->id, 'posted_on' => $this->today];
        $url = '/admin/finance';
        $this->post($url, ['kind' => 'invoice', 'reference' => 'INV', 'due_on' => $this->today] + $base)->assertSessionHasNoErrors();
        $payment = ['kind' => 'payment', 'reference' => 'PAY', 'amount' => 400] + $base;
        $this->post($url, $payment)->assertSessionHasNoErrors();
        $this->post($url, $payment)->assertSessionHasNoErrors();
        $this->postJson($url, ['amount' => 500] + $payment)->assertJsonValidationErrors('reference');
        $this->postJson($url, ['reference' => 'BIG', 'amount' => 700] + $payment)->assertJsonValidationErrors('amount');
        $return = ['kind' => 'return', 'reference' => 'RET', 'purchase_item_id' => $purchase->items[0]->id, 'quantity' => 3, 'note' => 'Kemasan rusak'] + $base;
        $this->post($url, $return)->assertSessionHasNoErrors();
        $this->postJson($url, ['reference' => 'BAD', 'quantity' => 8] + $return)->assertUnprocessable();
        $this->assertDatabaseHas('stock_balances', ['quantity' => 7]);
        $this->post($url, ['kind' => 'expense', 'amount' => 50, 'reference' => '=1+1', 'category' => 'Sewa'] + $base)->assertSessionHasNoErrors();
        $this->post($url, ['kind' => 'photo', 'reference' => 'Bukti', 'photo' => UploadedFile::fake()->image('nota.jpg')] + $base)->assertSessionHasNoErrors();
        $entry = FinanceEntry::where('kind', 'photo')->sole();
        $this->get("/admin/finance/{$entry->id}/photo")->assertOk();
        $this->get("/admin/purchases/{$purchase->id}")->assertOk();
        $this->get($url.'?branch='.$id)->assertInertia(fn ($page) => $page->where('current.cash', -450)->where('current.profit', -50)
            ->where('current.supplier_paid', 400)->where('bills.0.balance', 300));
        $this->get('/admin')->assertInertia(fn ($page) => $page->where('overview.0.profit', -50)->where('overview.0.due', 1));
        $download = $this->get('/admin/finance.xlsx?branch='.$id)->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($download->baseResponse->getFile()->getPathname()));
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('<t>=1+1</t>', $xml);
        $this->assertStringNotContainsString('<f>', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
        $zip->close();
        $other = Branch::factory()->create();
        $this->postJson($url, ['branch_id' => $other->id, 'reference' => 'OTHER'] + $payment)->assertNotFound();
        $this->actingAs(User::factory()->cashier()->for($other)->create());
        foreach (['/admin/finance', '/admin/finance.xlsx', "/admin/finance/{$entry->id}/photo", '/admin/stock/production'] as $path) {
            $this->getJson($path)->assertForbidden();
        }
        $this->postJson($url, $payment)->assertForbidden();
        $this->postJson('/admin/stock/production', [])->assertForbidden();
    }
}

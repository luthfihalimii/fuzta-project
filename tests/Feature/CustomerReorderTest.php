<?php

namespace Tests\Feature;

use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Modifier;
use App\Modules\Catalog\Models\ModifierGroup;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerToken;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerReorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_requires_the_order_owner_and_an_active_branch(): void
    {
        $branch = Branch::factory()->create();
        $inactive = Branch::factory()->create(['is_active' => false]);
        $owner = Customer::factory()->create();
        $other = Customer::factory()->create();
        $order = $this->customerOrder($owner, $branch);
        $path = "/api/v1/me/orders/{$order->public_token}/reorder";

        $this->getJson("{$path}?branch_id={$branch->id}")->assertUnauthorized();
        $missing = $this->getJson("{$path}?branch_id={$branch->id}", $this->bearer($other))
            ->assertNotFound();
        $headers = $this->bearer($owner);
        $this->getJson('/api/v1/me/orders/invalid-token/reorder?branch_id='.$branch->id, $headers)
            ->assertNotFound();
        $this->assertArrayNotHasKey('items', $missing->json());
        $this->getJson("{$path}?branch_id={$inactive->id}", $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('branch_id');
        $this->getJson("{$path}?branch_id={$branch->id}", $headers)->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_preview_checks_current_choices_and_shared_stock_for_the_selected_branch(): void
    {
        $original = Branch::factory()->create(['name' => 'Cabang Lama']);
        $target = Branch::factory()->create(['name' => 'Cabang Pilihan']);
        $customer = Customer::factory()->create();
        $order = $this->customerOrder($customer, $original);
        $ingredient = Ingredient::factory()->create();
        $product = $this->availableProduct($target, ['name' => 'Pizza Hari Ini']);
        $variant = ProductVariant::factory()->for($product)->create(['name' => 'Besar', 'price' => 60000]);
        $modifier = Modifier::factory()->create(['name' => 'Keju', 'price_delta' => 8000]);
        $product->modifierGroups()->attach($modifier->modifier_group_id);

        $this->recipeFor($product, $ingredient, 30);
        $this->recipeFor($variant, $ingredient, 4);
        $this->recipeFor($modifier, $ingredient, 5);
        $balance = StockBalance::factory()->for($target)->for($ingredient)->create(['quantity' => 18]);
        $reservedOrder = Order::factory()->for($target)->create();
        StockReservation::query()->create(['order_id' => $reservedOrder->id, 'stock_balance_id' => $balance->id, 'quantity' => 3]);

        foreach (range(1, 2) as $unused) {
            $item = OrderItem::factory()->for($order)->for($product)->create([
                'product_name' => 'Pizza Lama',
                'variant_id' => $variant->id,
                'variant_name' => 'Jumbo',
                'unit_price' => 50000,
            ]);
            $item->modifiers()->create(['modifier_id' => $modifier->id, 'modifier_name' => 'Keju', 'price_delta' => 5000]);
        }

        $retired = $this->availableProduct($target, ['is_active' => false]);
        OrderItem::factory()->for($order)->for($retired)->create();
        OrderItem::factory()->for($order)->for($this->availableProduct($original))->create();

        $oldVariant = ProductVariant::factory()->for($product)->create(['name' => 'Sedang', 'is_active' => false]);
        OrderItem::factory()->for($order)->for($product)->create([
            'variant_id' => $oldVariant->id,
            'variant_name' => 'Sedang',
        ]);

        $oldModifier = Modifier::factory()->create([
            'modifier_group_id' => $modifier->modifier_group_id,
            'name' => 'Nama Katalog Baru',
            'is_active' => false,
        ]);
        $oldChoice = OrderItem::factory()->for($order)->for($product)->create([
            'variant_id' => $variant->id,
            'variant_name' => 'Jumbo',
        ]);
        $oldChoice->modifiers()->create(['modifier_id' => $oldModifier->id, 'modifier_name' => 'Jamur', 'price_delta' => 5000]);

        $required = ModifierGroup::factory()->create(['name' => 'Saus', 'is_required' => true, 'min_select' => 1]);
        $changed = $this->availableProduct($target);
        $changed->modifierGroups()->attach($required);
        OrderItem::factory()->for($order)->for($changed)->create();
        OrderItem::factory()->for($order)->for($this->availableProduct($target))->create(['variant_name' => 'Varian Lama']);

        $this->getJson("/api/v1/me/orders/{$order->public_token}/reorder?branch_id={$target->id}", $this->bearer($customer))
            ->assertOk()
            ->assertJsonPath('original_branch.name', 'Cabang Lama')
            ->assertJsonPath('branch.name', 'Cabang Pilihan')
            ->assertJsonCount(8, 'items')
            ->assertJsonPath('items.0.product_name', 'Pizza Lama')
            ->assertJsonPath('items.0.previous_unit_price', 50000)
            ->assertJsonPath('items.0.current.product_name', 'Pizza Hari Ini')
            ->assertJsonPath('items.0.current.product_id', $product->id)
            ->assertJsonPath('items.0.current.variant_id', $variant->id)
            ->assertJsonPath('items.0.current.modifiers.0.modifier_id', $modifier->id)
            ->assertJsonPath('items.0.current.unit_price', 68000)
            ->assertJsonPath('items.1.current', null)
            ->assertJsonPath('items.1.unavailable_reason', 'Stok tidak cukup untuk jumlah ini di cabang pilihanmu.')
            ->assertJsonPath('items.2.unavailable_reason', 'Produk tidak tersedia.')
            ->assertJsonPath('items.3.unavailable_reason', 'Produk tidak tersedia di cabang ini.')
            ->assertJsonPath('items.4.unavailable_reason', 'Varian tidak tersedia untuk produk ini.')
            ->assertJsonPath('items.5.modifier_names.0', 'Jamur')
            ->assertJsonPath('items.5.unavailable_reason', 'Topping tidak tersedia untuk produk ini.')
            ->assertJsonPath('items.6.unavailable_reason', 'Pilih minimal 1 Saus.')
            ->assertJsonPath('items.7.unavailable_reason', 'Varian lama tidak tersedia untuk produk ini.');

        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('stock_reservations', 1);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_guest_checkout_uses_a_generic_error_for_unavailable_modifiers(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setTime(12, 0));
        Http::fake();
        $branch = Branch::factory()->create();
        $product = $this->availableProduct($branch);
        $inactive = Modifier::factory()->create(['is_active' => false, 'name' => 'Topping Nonaktif']);
        $detached = Modifier::factory()->create(['name' => 'Topping Belum Terbit']);
        $product->modifierGroups()->attach($inactive->modifier_group_id);

        foreach ([$inactive, $detached] as $modifier) {
            $payload = [
                'branch_id' => $branch->id,
                'fulfillment' => 'pickup',
                'customer_name' => 'Pelanggan Uji',
                'customer_phone' => '081234567890',
                'items' => [['product_id' => $product->id, 'quantity' => 1, 'modifier_ids' => [$modifier->id]]],
            ];

            foreach (['/api/v1/checkout/quote', '/api/v1/orders'] as $endpoint) {
                $this->postJson($endpoint, $payload, ['Idempotency-Key' => (string) Str::uuid()])
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors('items.0.modifier_ids')
                    ->assertJsonPath('message', 'Topping tidak tersedia untuk produk ini.');
            }
        }

        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    public function test_checkout_allows_the_same_modifier_on_separate_lines(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setTime(12, 0));
        config([
            'services.doku.client_id' => 'CLIENT-TEST',
            'services.doku.secret_key' => 'SECRET-TEST',
            'services.doku.base_url' => 'https://api-sandbox.doku.com',
        ]);
        Http::fake([
            'api-sandbox.doku.com/checkout/v1/payment' => Http::response([
                'message' => ['SUCCESS'],
                'response' => ['payment' => ['url' => 'https://sandbox.doku.com/checkout-link-v2/TEST']],
            ]),
        ]);

        $branch = Branch::factory()->create();
        $modifier = Modifier::factory()->create();
        $items = Product::factory()->count(2)->create()->map(function (Product $product) use ($branch, $modifier) {
            $product->branches()->attach($branch, ['is_available' => true]);
            $product->modifierGroups()->attach($modifier->modifier_group_id);

            return ['product_id' => $product->id, 'quantity' => 1, 'modifier_ids' => [$modifier->id]];
        })->all();

        $checkout = [
            'branch_id' => $branch->id,
            'fulfillment' => 'pickup',
            'customer_name' => 'Pelanggan Uji',
            'customer_phone' => '081234567890',
            'items' => $items,
        ];

        $duplicate = $checkout;
        $duplicate['items'][0]['modifier_ids'][] = $modifier->id;
        $this->postJson('/api/v1/checkout/quote', $duplicate)->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.modifier_ids');
        $this->postJson('/api/v1/orders', $duplicate, ['Idempotency-Key' => 'duplicate-in-line'])->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.modifier_ids');
        $this->assertDatabaseCount('orders', 0);

        $this->postJson('/api/v1/checkout/quote', $checkout)->assertOk();
        $this->postJson('/api/v1/orders', $checkout, ['Idempotency-Key' => 'same-modifier-two-lines'])->assertCreated();
        $this->assertCount(2, Order::query()->sole()->items);
        $this->assertDatabaseCount('order_item_modifiers', 2);
    }

    private function customerOrder(Customer $customer, Branch $branch): Order
    {
        return Order::factory()->for($customer)->for($branch)->create([
            'placed_by_id' => null,
            'public_token' => (string) Str::uuid(),
        ]);
    }

    /** @return array<string, string> */
    private function bearer(Customer $customer): array
    {
        $raw = (string) Str::uuid();
        CustomerToken::query()->create([
            'customer_id' => $customer->id,
            'token_hash' => hash('sha256', $raw),
            'expires_at' => now()->addDay(),
        ]);

        return ['Authorization' => 'Bearer '.$raw];
    }

    /** @param array<string, mixed> $attributes */
    private function availableProduct(Branch $branch, array $attributes = []): Product
    {
        $product = Product::factory()->create($attributes);
        $product->branches()->attach($branch, ['is_available' => true]);

        return $product;
    }

    private function recipeFor(Product|ProductVariant|Modifier $target, Ingredient $ingredient, int $quantity): void
    {
        $recipe = Recipe::factory()->for($target, 'recipeable')->create();
        $recipe->items()->create(['ingredient_id' => $ingredient->id, 'quantity' => $quantity]);
    }
}

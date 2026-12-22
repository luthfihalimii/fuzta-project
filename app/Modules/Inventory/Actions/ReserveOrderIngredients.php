<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Ordering\Models\Order;
use Illuminate\Validation\ValidationException;

class ReserveOrderIngredients
{
    public function __construct(private readonly ResolveOrderRequirements $resolveRequirements) {}

    public function __invoke(Order $order): void
    {
        if (config('inventory.deduct_on', 'preparing') !== 'preparing') {
            return;
        }

        ['quantities' => $requirements, 'complete' => $complete] = $this->resolveRequirements->forOrder($order, snapshot: true);

        // Dipanggil dalam transaksi pembuatan pesanan, sebelum order bisa dibayar.
        foreach ($requirements->sortKeys() as $ingredientId => $quantity) {
            $balance = StockBalance::query()
                ->where('branch_id', $order->branch_id)
                ->where('ingredient_id', $ingredientId)
                ->lockForUpdate()->first();

            if ($balance === null || $balance->availableQuantity() < $quantity) {
                $ingredient = Ingredient::query()->findOrFail($ingredientId);
                throw ValidationException::withMessages([
                    'stock' => "Stok {$ingredient->name} tidak cukup untuk pesanan ini.",
                ]);
            }

            StockReservation::query()->create([
                'order_id' => $order->id,
                'stock_balance_id' => $balance->id,
                'quantity' => $quantity,
            ]);
        }

        $order->forceFill(['stock_reserved_at' => now(), 'complete_recipe_coverage' => $complete])->save();
    }
}

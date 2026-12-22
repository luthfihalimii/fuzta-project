<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Ordering\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class ConsumeOrderIngredients
{
    public function __construct(
        private readonly ResolveOrderRequirements $resolveRequirements,
    ) {}

    public function __invoke(Order $order, ?User $actor): void
    {
        if ($actor === null) {
            throw new LogicException('Konsumsi bahan (Preparing) mensyaratkan aktor: staff yang mengaprovesi pesanan.');
        }

        if ($order->stock_reserved_at === null) {
            ['quantities' => $requirements, 'complete' => $complete] = $this->resolveRequirements->forOrder($order, snapshot: true);
            $order->forceFill(['complete_recipe_coverage' => $complete])->save();
        } else {
            $requirements = StockReservation::query()
                ->join('stock_balances', 'stock_balances.id', '=', 'stock_reservations.stock_balance_id')
                ->where('stock_reservations.order_id', $order->id)
                ->whereNull('stock_reservations.released_at')
                ->pluck('stock_reservations.quantity', 'stock_balances.ingredient_id');
        }

        if ($requirements->isEmpty()) {
            return;
        }

        $ingredients = Ingredient::query()
            ->findMany($requirements->keys())
            ->keyBy('id');

        DB::transaction(function () use ($order, $actor, $requirements, $ingredients): void {
            foreach ($requirements->sortKeys() as $ingredientId => $quantity) {
                $ingredient = $ingredients->get((int) $ingredientId);
                $quantity = (int) $quantity;
                $now = now();

                StockBalance::query()->insertOrIgnore([
                    'branch_id' => $order->branch_id,
                    'ingredient_id' => $ingredientId,
                    'quantity' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $balance = StockBalance::query()
                    ->where('branch_id', $order->branch_id)
                    ->where('ingredient_id', $ingredientId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $after = (int) $balance->quantity - $quantity;

                if ($balance->availableQuantity(excludingOrder: $order->id) < $quantity) {
                    throw ValidationException::withMessages([
                        'stock' => "Stok {$ingredient->name} tidak cukup untuk memulai pesanan.",
                    ]);
                }

                $balance->update(['quantity' => $after]);

                StockMovement::create([
                    'branch_id' => $order->branch_id,
                    'ingredient_id' => $ingredientId,
                    'unit_id' => $ingredient->base_unit_id,
                    'quantity' => -$quantity,
                    'type' => StockMovementType::Consumption,
                    'reason' => "Konsumsi pesanan {$order->order_number}",
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'actor_id' => $actor->id,
                ]);
            }

            StockReservation::releaseFor($order);
        });
    }
}

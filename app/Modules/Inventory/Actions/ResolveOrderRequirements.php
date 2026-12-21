<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Catalog\Models\Modifier;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use Illuminate\Support\Collection;

class ResolveOrderRequirements
{
    /**
     * Required base-unit quantity per ingredient for every line of the order.
     *
     * @return Collection<int, int<min, -1>|int<1, max>>
     */
    public function __invoke(Order $order): Collection
    {
        return $this->forOrder($order)['quantities'];
    }

    /** @return array{quantities: Collection<int, int<min, -1>|int<1, max>>, complete: bool} */
    public function forOrder(Order $order, bool $snapshot = false): array
    {
        ['items' => $items, 'complete' => $complete] = $this->itemSnapshot($order->items()->with('modifiers')->get());
        $requirements = [];

        foreach ($items as $itemId => $line) {
            if ($snapshot) {
                $order->items()->whereKey($itemId)->update(['recipe_quantities' => json_encode($line, JSON_THROW_ON_ERROR)]);
            }
            foreach ($line as $ingredientId => $quantity) {
                $requirements[$ingredientId] = ($requirements[$ingredientId] ?? 0) + $quantity;
            }
        }

        return [
            'quantities' => collect($requirements)->filter()->map(fn (int $quantity): int => $quantity),
            'complete' => $complete,
        ];
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @return array<int, array<int, int>> order item ID => ingredient ID => base-unit quantity
     */
    public function byItem(Collection $items): array
    {
        return $this->itemSnapshot($items)['items'];
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @return array{items: array<int, array<int, int>>, complete: bool}
     */
    private function itemSnapshot(Collection $items): array
    {
        if ($items->isEmpty()) {
            return ['items' => [], 'complete' => false];
        }

        $targets = [];
        foreach ($items as $item) {
            $targets[Product::class][] = $item->product_id;
            if ($item->variant_id !== null) {
                $targets[ProductVariant::class][] = $item->variant_id;
            }
            foreach ($item->modifiers as $modifier) {
                $targets[Modifier::class][] = $modifier->modifier_id;
            }
        }

        $recipes = $this->recipesFor($targets);

        $byItem = [];
        $complete = true;
        foreach ($items as $item) {
            $requirements = [];
            $base = $recipes[ProductVariant::class.':'.$item->variant_id]
                ?? $recipes[Product::class.':'.$item->product_id]
                ?? null;

            $complete = $this->accumulate($requirements, $base, $item->quantity) && $complete;

            foreach ($item->modifiers as $modifier) {
                $complete = $this->accumulate(
                    $requirements,
                    $recipes[Modifier::class.':'.$modifier->modifier_id] ?? null,
                    $item->quantity,
                ) && $complete;
            }

            $byItem[$item->id] = $requirements;
        }

        return ['items' => $byItem, 'complete' => $complete];
    }

    /**
     * @param  array<string, list<int>>  $targets
     * @return array<string, Recipe>
     */
    private function recipesFor(array $targets): array
    {
        $query = Recipe::query()->with('items');

        foreach ($targets as $type => $ids) {
            $query->orWhere(fn ($query) => $query->where('recipeable_type', $type)->whereIn('recipeable_id', $ids));
        }

        return $query->get()->keyBy(fn (Recipe $recipe): string => $recipe->recipeable_type.':'.$recipe->recipeable_id)->all();
    }

    /**
     * @param  array<int, int>  $requirements
     */
    private function accumulate(array &$requirements, ?Recipe $recipe, int $lineQuantity): bool
    {
        if ($recipe === null || $recipe->items->isEmpty()) {
            return false;
        }

        foreach ($recipe->items as $recipeItem) {
            $ingredientId = (int) $recipeItem->ingredient_id;
            $requirements[$ingredientId] = ($requirements[$ingredientId] ?? 0) + $recipeItem->quantity * $lineQuantity;
        }

        return true;
    }
}

<?php

namespace App\Modules\Customers\Actions;

use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Actions\PriceOrderItems;
use App\Modules\Inventory\Actions\ResolveOrderRequirements;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItemModifier;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class PreviewReorder
{
    public function __construct(
        private readonly PriceOrderItems $priceOrderItems,
        private readonly ResolveOrderRequirements $resolveRequirements,
    ) {}

    /** @return array<string, mixed> */
    public function __invoke(Order $order, Branch $branch): array
    {
        $order->load(['branch', 'items.modifiers', 'items.product']);
        $requirements = $this->resolveRequirements->byItem($order->items);
        $ingredientIds = collect($requirements)->flatMap(fn (array $line): array => array_keys($line))->unique()->all();
        $remaining = StockBalance::query()
            ->where('branch_id', $branch->id)
            ->whereIn('ingredient_id', $ingredientIds)
            ->withSum('activeReservations as reserved_quantity', 'quantity')
            ->get()
            ->mapWithKeys(fn (StockBalance $balance): array => [
                $balance->ingredient_id => $balance->quantity - (int) $balance->getAttribute('reserved_quantity'),
            ])
            ->all();

        $items = [];
        foreach ($order->items as $item) {
            $row = [
                'product_name' => $item->product_name,
                'variant_name' => $item->variant_name,
                'modifier_names' => $item->modifiers->pluck('modifier_name')->all(),
                'quantity' => $item->quantity,
                'previous_unit_price' => $item->unit_price,
                'current' => null,
                'unavailable_reason' => null,
            ];

            if ($item->variant_id === null && $item->variant_name !== null) {
                $row['unavailable_reason'] = 'Varian lama tidak tersedia untuk produk ini.';
                $items[] = $row;

                continue;
            }

            try {
                [$priced] = ($this->priceOrderItems)($branch->id, [[
                    'product_id' => $item->product_id,
                    'variant_id' => $item->variant_id,
                    'modifier_ids' => array_values($item->modifiers
                        ->map(fn (OrderItemModifier $modifier): int => $modifier->modifier_id)
                        ->all()),
                    'quantity' => $item->quantity,
                ]]);
            } catch (ValidationException $error) {
                $row['unavailable_reason'] = $error->getMessage();
                $items[] = $row;

                continue;
            }

            foreach ($requirements[$item->id] as $ingredientId => $quantity) {
                if ($quantity > ($remaining[$ingredientId] ?? 0)) {
                    $row['unavailable_reason'] = 'Stok tidak cukup untuk jumlah ini di cabang pilihanmu.';
                    $items[] = $row;

                    continue 2;
                }
            }

            foreach ($requirements[$item->id] as $ingredientId => $quantity) {
                $remaining[$ingredientId] = ($remaining[$ingredientId] ?? 0) - $quantity;
            }

            $row['current'] = Arr::except($priced, ['note']) + ['image_url' => $item->product?->imageUrl()];
            $items[] = $row;
        }

        return [
            'branch' => ['id' => $branch->id, 'name' => $branch->name],
            'original_branch' => ['id' => $order->branch_id, 'name' => $order->branch?->name],
            'items' => $items,
        ];
    }
}

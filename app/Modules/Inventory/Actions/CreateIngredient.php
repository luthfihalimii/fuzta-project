<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Approvals\Actions\SubmitApproval;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Ingredient;
use Illuminate\Support\Facades\DB;

class CreateIngredient
{
    public function __construct(private readonly SubmitApproval $submitApproval) {}

    /** @param array<string, mixed> $data */
    public function __invoke(User $actor, array $data): Ingredient
    {
        return DB::transaction(function () use ($actor, $data): Ingredient {
            $ingredient = Ingredient::create([
                'name' => $data['name'],
                'base_unit_id' => $data['base_unit_id'],
                'low_stock_threshold' => $data['low_stock_threshold'],
            ]);

            if (isset($data['opening_quantity'])) {
                $this->submitApproval->stock(
                    $actor,
                    (int) $data['opening_branch_id'],
                    $ingredient->id,
                    (int) $data['opening_quantity'],
                    StockMovementType::Opening,
                    $data['opening_reason'],
                    "ingredient-opening-{$ingredient->id}",
                );
            }

            return $ingredient;
        });
    }
}

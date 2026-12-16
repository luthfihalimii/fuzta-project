<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Branches\Models\Branch;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Queries\SupplierPriceHistory;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierPriceHistoryController
{
    public function __invoke(Request $request, SupplierPriceHistory $history): Response
    {
        $filters = $request->validate([
            'branch' => ['nullable', 'integer', 'exists:branches,id'],
            'supplier' => ['nullable', 'integer', 'exists:suppliers,id'],
            'ingredient' => ['nullable', 'integer', 'exists:ingredients,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);

        $prices = $history->rows()
            ->when($filters['branch'] ?? null, fn ($query, $branch) => $query->where('supplier_prices.branch_id', $branch))
            ->when($filters['supplier'] ?? null, fn ($query, $supplier) => $query->where('supplier_prices.supplier_id', $supplier))
            ->when($filters['ingredient'] ?? null, fn ($query, $ingredient) => $query->where('supplier_prices.ingredient_id', $ingredient))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('received_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('received_at', '<=', $to))
            ->join('suppliers', 'suppliers.id', '=', 'supplier_prices.supplier_id')
            ->join('ingredients', 'ingredients.id', '=', 'supplier_prices.ingredient_id')
            ->join('branches', 'branches.id', '=', 'supplier_prices.branch_id')
            ->join('units as purchase_unit', 'purchase_unit.id', '=', 'supplier_prices.unit_id')
            ->leftJoin('units as base_unit', 'base_unit.id', '=', 'supplier_prices.base_unit_id')
            ->select([
                'purchase_item_id', 'purchase_id', 'received_at', 'reference', 'quantity', 'unit_price',
                'suppliers.name as supplier_name', 'ingredients.name as ingredient_name',
                'branches.name as branch_name', 'purchase_unit.code as purchase_unit',
                'base_unit.code as base_unit',
            ])
            ->selectRaw('ROUND(line_total::numeric / base_quantity, 6)::text AS base_unit_price')
            ->orderByDesc('received_at')
            ->orderByDesc('purchase_item_id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('admin/purchases/Prices', [
            'filters' => $filters,
            'prices' => $prices,
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
            'ingredients' => Ingredient::query()->orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }
}

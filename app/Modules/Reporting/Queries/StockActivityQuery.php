<?php

namespace App\Modules\Reporting\Queries;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\StockCount;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class StockActivityQuery
{
    /**
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function snapshot(Closure $read): mixed
    {
        if (DB::transactionLevel() > 0) {
            return $read();
        }

        return DB::transaction(function () use ($read) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');

            return $read();
        });
    }

    public function __invoke(CarbonImmutable $from, CarbonImmutable $to, ?int $branchId, ?int $ingredientId): Builder
    {
        $waste = DB::table('stock_movements')
            ->where('type', StockMovementType::Waste->value)
            ->selectRaw("id AS event_id, branch_id, ingredient_id, unit_id, created_at, -quantity AS quantity, reason AS note, 'waste' AS kind, id AS reference_id, NULL AS system_quantity, NULL AS counted_quantity, id AS movement_id");

        $correction = DB::table('stock_movements AS correction')
            ->select('correction.id')
            ->where('correction.type', StockMovementType::CountCorrection->value)
            ->where('correction.reference_type', StockCount::class)
            ->whereColumn('correction.reference_id', 'counts.id')
            ->whereColumn('correction.branch_id', 'counts.branch_id')
            ->whereColumn('correction.ingredient_id', 'items.ingredient_id')
            ->orderBy('correction.id')
            ->limit(1);

        $counts = DB::table('stock_count_items AS items')
            ->join('stock_counts AS counts', 'counts.id', '=', 'items.stock_count_id')
            ->join('ingredients AS counted', 'counted.id', '=', 'items.ingredient_id')
            ->where('items.difference', '!=', 0)
            ->selectRaw("items.id, counts.branch_id, items.ingredient_id, counted.base_unit_id, counts.created_at, items.difference, counts.note, 'opname', counts.id, items.system_quantity, items.counted_quantity")
            ->selectSub($correction, 'movement_id');

        return DB::query()->fromSub($waste->unionAll($counts), 'activity')
            ->join('branches', 'branches.id', '=', 'activity.branch_id')
            ->join('ingredients', 'ingredients.id', '=', 'activity.ingredient_id')
            ->join('units', 'units.id', '=', 'activity.unit_id')
            ->where('activity.created_at', '>=', $from->utc())
            ->where('activity.created_at', '<', $to->addDay()->startOfDay()->utc())
            ->when($branchId !== null, fn (Builder $query) => $query->where('activity.branch_id', $branchId))
            ->when($ingredientId !== null, fn (Builder $query) => $query->where('activity.ingredient_id', $ingredientId));
    }

    public function summary(Builder $activity): Builder
    {
        return (clone $activity)
            ->select('activity.branch_id', 'branches.code AS branch_code', 'activity.ingredient_id', 'ingredients.name AS ingredient_name', 'units.code AS unit')
            ->selectRaw("SUM(CASE WHEN activity.kind = 'waste' THEN activity.quantity ELSE 0 END)::bigint AS waste")
            ->selectRaw("SUM(CASE WHEN activity.kind = 'opname' AND activity.quantity > 0 THEN activity.quantity ELSE 0 END)::bigint AS overage")
            ->selectRaw("SUM(CASE WHEN activity.kind = 'opname' AND activity.quantity < 0 THEN -activity.quantity ELSE 0 END)::bigint AS shortage")
            ->groupBy('activity.branch_id', 'branches.code', 'activity.ingredient_id', 'ingredients.name', 'units.code')
            ->orderBy('branches.code')->orderBy('ingredients.name')->orderBy('activity.ingredient_id')->orderBy('units.code');
    }

    public function details(Builder $activity, bool $includeAuditContext = true): Builder
    {
        $reference = "CASE WHEN activity.kind = 'waste' THEN 'Mutasi #' ELSE 'Opname #' END";

        return (clone $activity)
            ->select('activity.event_id', 'activity.kind', 'activity.created_at', 'activity.quantity', 'branches.code AS branch_code', 'ingredients.name AS ingredient_name', 'units.code AS unit')
            ->when($includeAuditContext, fn (Builder $query) => $query->addSelect('activity.note', 'activity.system_quantity', 'activity.counted_quantity', 'activity.movement_id'))
            ->selectRaw("($reference) || activity.reference_id AS reference")
            ->orderByDesc('activity.created_at')
            ->orderBy('activity.kind')
            ->orderByDesc('activity.event_id');
    }
}

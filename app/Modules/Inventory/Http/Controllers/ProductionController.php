<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Support\BranchPresenter;
use App\Modules\Inventory\Actions\LotLedger;
use App\Modules\Inventory\Actions\RecordProduction;
use App\Modules\Ordering\Actions\ResolvePosBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProductionController extends Controller
{
    public function index(Request $request, ResolvePosBranch $resolve): Response
    {
        $request->validate(['branch' => ['nullable', 'integer', 'exists:branches,id']]);
        $branch = $resolve($request->user(), $request->integer('branch') ?: null);
        abort_unless($branch && (! $request->integer('branch') || $request->integer('branch') === $branch->id), 404);
        $today = now('Asia/Jakarta');
        $since = $today->copy()->startOfDay()->subDays(29)->utc();
        $consumption = DB::table('stock_movements')->where('branch_id', $branch->id)->where('created_at', '>=', $since)
            ->groupBy('ingredient_id')->selectRaw("ingredient_id, SUM(CASE WHEN type IN ('consumption','consumption_reversal') THEN -quantity ELSE 0 END)::bigint AS used,
            SUM(CASE WHEN type IN ('production_input','waste') THEN -quantity ELSE 0 END)::bigint AS other_usage");
        $counts = DB::table('stock_count_items as i')->join('stock_counts as c', 'c.id', '=', 'i.stock_count_id')
            ->where('c.branch_id', $branch->id)->where('c.created_at', '>=', $since)
            ->where('i.difference', '!=', 0)->groupBy('i.ingredient_id', 'c.note')
            ->selectRaw('i.ingredient_id,c.note,SUM(i.difference)::bigint AS difference,COUNT(*) AS frequency');

        return Inertia::render('admin/stock/Production', [
            'branch' => $branch->id, 'branches' => BranchPresenter::options(), 'today' => $today->toDateString(),
            'warning' => $today->copy()->addDays(7)->toDateString(),
            'ingredients' => DB::table('ingredients as i')->join('units as u', 'u.id', '=', 'i.base_unit_id')
                ->leftJoinSub($consumption, 'used', 'used.ingredient_id', '=', 'i.id')
                ->leftJoin('stock_balances as b', fn ($join) => $join->on('b.ingredient_id', '=', 'i.id')->where('b.branch_id', $branch->id))
                ->selectRaw('i.id,i.name,u.code,COALESCE(b.quantity,0) as quantity,COALESCE(used.used,0) as used,COALESCE(used.other_usage,0) as other_usage')
                ->orderBy('i.name')->get(),
            'lots' => LotLedger::balances($branch->id)->get(),
            'counts' => $counts->get(),
            'runs' => DB::table('production_runs')->where('branch_id', $branch->id)->latest('id')->limit(50)->get(['id', 'ingredient_id', 'batch_code', 'output_quantity', 'waste', 'cost']),
        ]);
    }

    public function store(Request $request, RecordProduction $record): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'batch_code' => ['required', 'string', 'max:80'],
            'expires_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'output_quantity' => ['required', 'integer', 'between:1,1000000000'],
            'waste' => ['required', 'integer', 'between:0,1000000000'],
            'inputs' => ['required', 'array', 'min:1', 'max:100'],
            'inputs.*.ingredient_id' => ['required', 'integer', 'distinct', 'exists:ingredients,id'],
            'inputs.*.quantity' => ['required', 'integer', 'between:1,1000000000'],
        ]);
        $record($request->user(), $data);

        return back()->with('success', 'Produksi tercatat.');
    }
}

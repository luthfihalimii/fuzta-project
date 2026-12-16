<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Support\BranchPresenter;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Reporting\Actions\ExportStockReport;
use App\Modules\Reporting\Queries\DailySalesQuery;
use App\Modules\Reporting\Queries\IngredientMarginQuery;
use App\Modules\Reporting\Queries\ProductSalesQuery;
use App\Modules\Reporting\Queries\StockActivityQuery;
use App\Modules\Reporting\Queries\StockReportQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function sales(
        Request $request,
        DailySalesQuery $dailySales,
        ProductSalesQuery $productSales,
        IngredientMarginQuery $ingredientMargin,
    ): Response {
        [$from, $to, $branchId] = $this->dateRange($request);
        $report = DB::transaction(function () use ($from, $to, $branchId, $dailySales, $productSales, $ingredientMargin): array {
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }

            $productReport = $productSales($from, $to, $branchId);

            return [
                'filters' => [
                    'from' => $from->toDateString(),
                    'to' => $to->toDateString(),
                    'branch' => $branchId,
                ],
                'branches' => BranchPresenter::options(),
                'sales' => $dailySales($from, $to, $branchId),
                'ingredient_margin' => $ingredientMargin($from, $to, $branchId),
                'products' => $productReport['products'],
                'modifiers' => $productReport['modifiers'],
            ];
        });

        return Inertia::render('admin/reports/Sales', $report);
    }

    public function stock(
        Request $request,
        StockReportQuery $stockReport,
        StockActivityQuery $stockActivity,
    ): Response {
        [$from, $to, $branchId, $ingredientId] = $this->stockFilters($request);

        return $stockActivity->snapshot(function () use ($from, $to, $branchId, $ingredientId, $stockReport, $stockActivity): Response {
            $activity = $stockActivity($from, $to, $branchId, $ingredientId);

            return Inertia::render('admin/reports/Stock', [
                'filters' => [
                    'from' => $from->toDateString(),
                    'to' => $to->toDateString(),
                    'branch' => $branchId,
                    'ingredient' => $ingredientId,
                ],
                'branches' => Branch::query()->orderBy('code')->get(['id', 'code', 'name', 'is_active']),
                'ingredients' => Ingredient::query()->orderBy('name')->get(['id', 'name']),
                ...$stockReport($branchId, $ingredientId, $from, $to),
                'summary' => $stockActivity->summary($activity)->get(),
                'details' => $stockActivity->details($activity)
                    ->paginate(25)->withQueryString()->fragment('detail-waste-opname')
                    ->through(function (stdClass $row): stdClass {
                        $row->created_at = CarbonImmutable::parse($row->created_at, 'UTC')->toIso8601String();

                        return $row;
                    }),
            ]);
        });
    }

    public function stockCsv(Request $request, ExportStockReport $export): StreamedResponse
    {
        return $export(...$this->stockFilters($request));
    }

    /** @return array{CarbonImmutable, CarbonImmutable, ?int, ?int} */
    private function stockFilters(Request $request): array
    {
        [$from, $to, $branchId] = $this->dateRange($request, defaultDays: 30);
        $data = $request->validate(['ingredient' => ['nullable', 'integer', 'exists:ingredients,id']]);

        return [$from, $to, $branchId, isset($data['ingredient']) ? (int) $data['ingredient'] : null];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: ?int}
     */
    private function dateRange(Request $request, int $defaultDays = 1): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'branch' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $today = CarbonImmutable::now('Asia/Jakarta');
        $from = CarbonImmutable::parse($data['from'] ?? $today->subDays($defaultDays - 1)->toDateString(), 'Asia/Jakarta')->startOfDay();
        $to = CarbonImmutable::parse($data['to'] ?? $today->toDateString(), 'Asia/Jakarta')->endOfDay();

        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages([
                'from' => 'Tanggal awal tidak boleh setelah tanggal akhir.',
            ]);
        }

        $branchId = isset($data['branch']) && (int) $data['branch'] > 0
            ? (int) $data['branch']
            : null;

        return [$from, $to, $branchId];
    }
}

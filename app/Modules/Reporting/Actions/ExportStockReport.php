<?php

namespace App\Modules\Reporting\Actions;

use App\Modules\Reporting\Queries\StockActivityQuery;
use App\Modules\Reporting\Queries\StockReportQuery;
use Carbon\CarbonImmutable;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportStockReport
{
    public function __construct(
        private readonly StockReportQuery $stockReport,
        private readonly StockActivityQuery $stockActivity,
    ) {}

    public function __invoke(CarbonImmutable $from, CarbonImmutable $to, ?int $branchId, ?int $ingredientId): StreamedResponse
    {
        $filename = sprintf('laporan-stok-%s-%s.csv', $from->toDateString(), $to->toDateString());

        return response()->streamDownload(fn () => $this->stockActivity->snapshot(function () use ($from, $to, $branchId, $ingredientId): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new RuntimeException('Gagal membuka stream CSV laporan stok.');
            }

            try {
                fputcsv($output, ['Jenis', 'Waktu (WIB)', 'Cabang', 'Bahan', 'Satuan', 'Saldo fisik', 'Ambang', 'Stok rendah', 'Bahan terbuang', 'Selisih lebih', 'Selisih kurang', 'Referensi'], escape: '');

                foreach ($this->stockReport->balances($branchId, $ingredientId) as $row) {
                    $this->write($output, ['Saldo fisik', '', $row['branch_code'], $row['ingredient_name'], $row['unit'], $row['quantity'], $row['low_stock_threshold'], $row['is_low_stock'] ? 'Ya' : 'Tidak', '', '', '', '']);
                }

                $activity = ($this->stockActivity)($from, $to, $branchId, $ingredientId);
                foreach ($this->stockActivity->summary($activity)->lazy(250) as $row) {
                    $this->write($output, ['Ringkasan', '', $row->branch_code, $row->ingredient_name, $row->unit, '', '', '', (int) $row->waste, (int) $row->overage, (int) $row->shortage, '']);
                }

                foreach ($this->stockActivity->details($activity, includeAuditContext: false)->lazy(250) as $row) {
                    $isWaste = $row->kind === 'waste';
                    $quantity = (int) $row->quantity;
                    $time = CarbonImmutable::parse($row->created_at, 'UTC')->setTimezone('Asia/Jakarta')->toDateTimeString();
                    $this->write($output, [
                        $isWaste ? 'Bahan terbuang' : 'Selisih opname',
                        $time, $row->branch_code, $row->ingredient_name, $row->unit, '', '', '',
                        $isWaste ? $quantity : '',
                        ! $isWaste && $quantity > 0 ? $quantity : '',
                        ! $isWaste && $quantity < 0 ? -$quantity : '',
                        $row->reference,
                    ]);
                }
            } finally {
                fclose($output);
            }
        }), $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * @param  resource  $output
     * @param  list<int|string>  $cells
     */
    private function write($output, array $cells): void
    {
        $safeCells = array_map(
            fn (int|string $value) => is_string($value) && preg_match('/\A[\s\p{Cf}]*[=+\-@]|\A[\t\r\n]/u', $value) ? "'".$value : $value,
            $cells,
        );

        fputcsv($output, $safeCells, escape: '');
    }
}

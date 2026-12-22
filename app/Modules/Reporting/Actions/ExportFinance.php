<?php

namespace App\Modules\Reporting\Actions;

use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use ZipArchive;

class ExportFinance
{
    /** @param array<string,mixed> $report */
    public function __invoke(int $branch, array $report): BinaryFileResponse
    {
        $now = $report['current'];
        $prior = $report['previous'];
        $rows = [['Cabang', $branch], ['Periode WIB', $now['from'].' / '.$now['to'], $prior['from'].' / '.$prior['to']]];
        foreach (['gross' => 'Omzet', 'orders' => 'Pesanan', 'average' => 'Rata-rata', 'net' => 'Pendapatan menu bersih', 'cost' => 'HPP diketahui', 'incomplete' => 'Pesanan tanpa HPP lengkap', 'expenses' => 'Beban', 'profit' => 'Estimasi laba operasional', 'received' => 'Penerimaan', 'refunds' => 'Refund', 'voids' => 'Void', 'supplier_paid' => 'Pembayaran pemasok', 'credits' => 'Pengembalian pemasok', 'cash' => 'Arus kas bersih tercatat'] as $key => $label) {
            $rows[] = [$label, $now[$key] ?? 'Belum lengkap', $prior[$key] ?? 'Belum lengkap'];
        }
        $rows[] = ['Menu', 'Pendapatan bersih', 'HPP', 'Margin'];
        foreach ($now['menus'] as $menu) {
            $rows[] = array_values($menu);
        }
        $rows[] = ['Pemasok', 'Pembelian', 'Jatuh tempo', 'Saldo saat ini'];
        foreach ($report['bills'] as $bill) {
            $rows[] = [$bill->name, $bill->id, $bill->due_on, $bill->balance === null ? 'Belum dikonfirmasi' : (int) $bill->balance];
        }
        $rows[] = ['Tanggal', 'Jenis', 'Referensi', 'Pembelian', 'Kategori', 'Nominal', 'Catatan'];
        foreach ($report['entries'] as $e) {
            $rows[] = [$e->posted_on, $e->kind, $e->reference, $e->purchase_id, $e->category, $e->amount, $e->note];
        }
        $path = tempnam(sys_get_temp_dir(), 'fuzta-');
        if (! $path) {
            throw new RuntimeException('File sementara tidak tersedia.');
        }
        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuka arsip.');
            }
            $rels = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
            $sheet = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $zip->addFromString('xl/workbook.xml', "<workbook xmlns=\"$sheet\" xmlns:r=\"$rels\"><sheets><sheet name=\"Keuangan\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
            foreach (['_rels/.rels' => ['officeDocument', 'xl/workbook.xml'], 'xl/_rels/workbook.xml.rels' => ['worksheet', 'worksheets/sheet1.xml']] as $file => [$type,$target]) {
                $zip->addFromString($file, "<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"$rels/$type\" Target=\"$target\"/></Relationships>");
            }
            $xml = "<worksheet xmlns=\"$sheet\"><cols><col min=\"1\" max=\"7\" width=\"28\" customWidth=\"1\"/></cols><sheetData>";
            foreach ($rows as $row) {
                $xml .= '<row>';
                foreach ($row as $cell) {
                    $xml .= is_int($cell) ? "<c><v>$cell</v></c>" : '<c t="inlineStr"><is><t>'.htmlspecialchars((string) ($cell ?? '—'), ENT_XML1 | ENT_DISALLOWED | ENT_SUBSTITUTE, 'UTF-8').'</t></is></c>';
                }
                $xml .= '</row>';
            }
            if (! $zip->addFromString('xl/worksheets/sheet1.xml', $xml.'</sheetData></worksheet>') || ! $zip->close()) {
                throw new RuntimeException('Ekspor gagal.');
            }

            return response()->download($path, "keuangan-{$branch}-{$now['from']}-{$now['to']}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private,no-store'])->deleteFileAfterSend();
        } catch (Throwable $error) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $error;
        }
    }
}

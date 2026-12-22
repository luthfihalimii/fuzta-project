<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Support\BranchPresenter;
use App\Modules\Reporting\Actions\ExportFinance;
use App\Modules\Reporting\Actions\RecordFinanceEntry;
use App\Modules\Reporting\Models\FinanceEntry;
use App\Modules\Reporting\Queries\FinanceReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function index(Request $request, FinanceReport $report, ExportFinance $export): Response|BinaryFileResponse
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'branch' => ['nullable', 'integer', 'exists:branches,id']]);
        $branches = BranchPresenter::options();
        $branch = (int) ($data['branch'] ?? $branches[0]['id'] ?? 0);
        abort_unless(in_array($branch, array_column($branches, 'id'), true) && $request->user()->hasBranchAccess($branch), 403);
        $today = CarbonImmutable::now('Asia/Jakarta');
        $from = CarbonImmutable::parse($data['from'] ?? $today->startOfMonth()->toDateString(), 'Asia/Jakarta')->startOfDay();
        $to = CarbonImmutable::parse($data['to'] ?? $today->toDateString(), 'Asia/Jakarta')->endOfDay();
        if ($from > $to || $to >= $from->addDays(366)) {
            throw ValidationException::withMessages(['from' => 'Pilih periode berurutan hingga 366 hari.']);
        }
        $result = $report($branch, $from, $to);
        if ($request->routeIs('admin.finance.download')) {
            return $export($branch, $result);
        }

        return Inertia::render('admin/reports/Finance', $result + ['branches' => $branches, 'branch' => $branch, 'today' => $today->toDateString()]);
    }

    public function store(Request $request, RecordFinanceEntry $record): RedirectResponse
    {
        $today = now('Asia/Jakarta')->toDateString();
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'kind' => ['required', 'in:invoice,photo,payment,credit,return,expense'],
            'reference' => ['required', 'string', 'max:100'],
            'posted_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'note' => ['required_if:kind,return', 'nullable', 'string', 'max:500'],
            'purchase_id' => ['exclude_if:kind,expense', 'required', 'integer'],
            'purchase_item_id' => ['exclude_unless:kind,return', 'required', 'integer'],
            'quantity' => ['exclude_unless:kind,return', 'required', 'integer', 'min:1'],
            'category' => ['exclude_unless:kind,expense', 'required', 'string', 'max:80'],
            'cash_movement_id' => ['exclude_unless:kind,expense,payment', 'nullable', 'integer'],
            'amount' => ['exclude_unless:kind,expense,payment,credit', 'required', 'integer', 'between:1,1000000000000'],
            'due_on' => ['exclude_unless:kind,invoice', 'required', 'date_format:Y-m-d'],
            'photo' => ['required_if:kind,photo', 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);
        $record($request->user(), $data);

        return back()->with('success', 'Transaksi tercatat.');
    }

    public function photo(Request $request, FinanceEntry $entry): StreamedResponse
    {
        abort_unless($request->user()->hasBranchAccess($entry->branch_id) && $entry->photo, 404);

        return Storage::disk('local')->download($entry->photo, 'nota-'.$entry->id.'.'.pathinfo($entry->photo, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}

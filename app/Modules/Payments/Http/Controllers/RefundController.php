<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Actions\RecordRefund;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RefundController extends Controller
{
    public function proof(Request $request, Order $order, int $refund): StreamedResponse
    {
        abort_unless($request->user()->isOwner() && $request->user()->hasBranchAccess($order->branch_id), 403);
        $path = $order->payment?->refunds()->whereKey($refund)->value('proof_path');
        abort_unless(is_string($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'refund-'.$refund.'.'.pathinfo($path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(Request $request, Order $order, RecordRefund $recordRefund): JsonResponse
    {
        $data = $request->validate([
            'proof' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'amount' => ['required', 'integer', 'min:1'],
            'qris_amount' => ['nullable', 'integer', 'min:0', 'lte:amount'],
            'reference' => ['required', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:500'],
            'refunded_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);

        $refundedAt = isset($data['refunded_at'])
            ? CarbonImmutable::parse($data['refunded_at'], 'Asia/Jakarta')->utc()
            : null;

        if ($refundedAt?->isFuture()) {
            throw ValidationException::withMessages(['refunded_at' => 'Waktu refund belum terjadi.']);
        }

        $refund = $recordRefund(
            $order,
            $request->user(),
            (int) $data['amount'],
            $data['reference'],
            $data['reason'],
            $refundedAt,
            isset($data['qris_amount']) ? (int) $data['qris_amount'] : null,
            $request->file('proof'),
        );

        return response()->json([
            'refund_id' => $refund->id,
            'amount' => $refund->amount,
        ], $refund->wasRecentlyCreated ? 201 : 200);
    }
}

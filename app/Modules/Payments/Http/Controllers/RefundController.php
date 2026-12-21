<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Actions\RecordRefund;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RefundController extends Controller
{
    public function store(Request $request, Order $order, RecordRefund $recordRefund): JsonResponse
    {
        $data = $request->validate([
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
        );

        return response()->json([
            'refund_id' => $refund->id,
            'amount' => $refund->amount,
        ], $refund->wasRecentlyCreated ? 201 : 200);
    }
}

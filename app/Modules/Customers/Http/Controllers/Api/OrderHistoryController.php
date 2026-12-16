<?php

namespace App\Modules\Customers\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\Branch;
use App\Modules\Customers\Actions\PreviewReorder;
use App\Modules\Customers\Models\Customer;
use App\Modules\Ordering\Support\CustomerOrderSummaryPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OrderHistoryController extends Controller
{
    public function __invoke(Request $request, CustomerOrderSummaryPayload $payload): JsonResponse
    {
        $customer = $request->attributes->get('customer');

        // Route digarap customer.auth; cek ini defensif.
        if (! $customer instanceof Customer) {
            abort(401, 'Silakan masuk terlebih dahulu.');
        }

        $orders = $customer->orders()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10);

        return response()->json([
            'orders' => array_map(
                fn ($order) => $payload($order),
                $orders->items(),
            ),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    public function reorder(Request $request, string $token, PreviewReorder $preview): JsonResponse
    {
        $customer = $request->attributes->get('customer');
        if (! $customer instanceof Customer) {
            abort(401, 'Silakan masuk terlebih dahulu.');
        }

        abort_unless(Str::isUuid($token), 404);
        $order = $customer->orders()->where('public_token', $token)->first();
        abort_if($order === null, 404);

        $validated = $request->validate(['branch_id' => ['required', 'integer', 'exists:branches,id,is_active,true']]);
        $branch = Branch::query()->where('is_active', true)->findOrFail((int) $validated['branch_id']);

        return response()->json($preview($order, $branch))->header('Cache-Control', 'private, no-store');
    }
}

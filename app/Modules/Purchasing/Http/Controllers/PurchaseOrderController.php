<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Support\BranchPresenter;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Purchasing\Actions\ManagePurchaseOrders;
use App\Modules\Purchasing\Data\RecordPurchaseData;
use App\Modules\Purchasing\Enums\PurchaseOrderStatus;
use App\Modules\Purchasing\Http\Requests\ReceivePurchaseOrderRequest;
use App\Modules\Purchasing\Http\Requests\StorePurchaseOrderRequest;
use App\Modules\Purchasing\Models\Purchase;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderItem;
use App\Modules\Purchasing\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseOrderController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/purchases/orders/Index', [
            'orders' => PurchaseOrder::query()
                ->with(['branch:id,name', 'supplier:id,name'])
                ->latest('id')
                ->simplePaginate(25)
                ->through($this->row(...)),
            'branches' => BranchPresenter::options(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'ingredients' => Ingredient::query()->orderBy('name')->get(['id', 'name', 'base_unit_id']),
            'units' => Unit::query()->orderBy('name')->get(['id', 'code']),
        ]);
    }

    public function show(PurchaseOrder $purchaseOrder): Response
    {
        $purchaseOrder->load(['branch:id,name', 'supplier:id,name', 'items.ingredient:id,name', 'items.unit:id,code', 'receipts']);

        return Inertia::render('admin/purchases/orders/Show', [
            'order' => [
                ...$this->row($purchaseOrder),
                'approved_date' => $purchaseOrder->approved_at?->setTimezone('Asia/Jakarta')->toDateString(),
                'can_approve' => $purchaseOrder->status === PurchaseOrderStatus::Draft,
                'can_receive' => $purchaseOrder->status->canReceive(),
                'can_cancel' => ! in_array($purchaseOrder->status, [PurchaseOrderStatus::Received, PurchaseOrderStatus::Cancelled], true),
                'cancel_reason' => $purchaseOrder->cancel_reason,
                'items' => $purchaseOrder->items->map(fn (PurchaseOrderItem $line) => [
                    'id' => $line->id,
                    'ingredient' => $line->ingredient?->name,
                    'unit' => $line->unit?->code,
                    'quantity' => $line->quantity,
                    'received_quantity' => $line->received_quantity,
                    'unit_price' => $line->unit_price,
                ])->values(),
                'receipts' => $purchaseOrder->receipts->map(fn (Purchase $receipt) => [
                    'id' => $receipt->id,
                    'date' => $receipt->received_at->format('Y-m-d'),
                    'reference' => $receipt->reference,
                    'total' => $receipt->total,
                ])->sortByDesc('id')->values(),
            ],
            'today' => now('Asia/Jakarta')->toDateString(),
        ]);
    }

    public function store(StorePurchaseOrderRequest $request, ManagePurchaseOrders $orders): RedirectResponse
    {
        $data = $request->validated();
        $order = $orders->create($request->user(), new RecordPurchaseData(
            branchId: (int) $data['branch_id'],
            supplierId: (int) $data['supplier_id'],
            receivedAt: now('Asia/Jakarta')->toDateString(),
            reference: null,
            idempotencyKey: $data['idempotency_key'],
            items: array_values(array_map(fn (array $line) => [
                'ingredient_id' => (int) $line['ingredient_id'],
                'unit_id' => (int) $line['unit_id'],
                'quantity' => (int) $line['quantity'],
                'unit_price' => (int) $line['unit_price'],
            ], $data['items'])),
        ));

        return redirect("/admin/purchase-orders/{$order->id}")->with('success', 'Draf PO tersimpan.');
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder, ManagePurchaseOrders $orders): RedirectResponse
    {
        $orders->approve($request->user(), $purchaseOrder);

        return back()->with('success', 'PO disetujui. Barang bisa diterima.');
    }

    public function receive(ReceivePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder, ManagePurchaseOrders $orders): RedirectResponse
    {
        $data = $request->validated();
        $receipt = $orders->receive(
            $request->user(),
            $purchaseOrder,
            $data['idempotency_key'],
            $data['received_at'],
            $data['reference'] ?? null,
            array_values(array_map(fn (array $line) => [
                'purchase_order_item_id' => (int) $line['purchase_order_item_id'],
                'batch_code' => $line['batch_code'] ?? null,
                'expires_on' => $line['expires_on'] ?? null,
                'quantity' => (int) $line['quantity'],
            ], $data['items'])),
        );

        return back()->with('success', "Penerimaan #{$receipt->id} tercatat.");
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder, ManagePurchaseOrders $orders): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $orders->cancel($request->user(), $purchaseOrder, $data['reason']);

        return back()->with('success', 'Sisa barang pada PO dibatalkan.');
    }

    /** @return array<string, mixed> */
    private function row(PurchaseOrder $order): array
    {
        return [
            'id' => $order->id,
            'branch' => $order->branch?->name,
            'supplier' => $order->supplier?->name,
            'created_date' => $order->created_at?->setTimezone('Asia/Jakarta')->toDateString(),
            'total' => $order->total,
            'status' => $order->status->label(),
        ];
    }
}

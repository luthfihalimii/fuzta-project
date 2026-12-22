<?php

namespace App\Modules\Approvals\Actions;

use App\Models\User;
use App\Modules\Approvals\Models\Approval;
use App\Modules\Identity\Actions\WriteAuditLog;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Purchasing\Actions\RecordPurchase;
use App\Modules\Purchasing\Data\RecordPurchaseData;
use App\Modules\Purchasing\Models\Purchase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubmitApproval
{
    public function __construct(
        private readonly RecordPurchase $recordPurchase,
        private readonly WriteAuditLog $audit,
    ) {}

    public function purchase(User $actor, RecordPurchaseData $data): Approval|Purchase
    {
        abort_unless($actor->hasBranchAccess($data->branchId), 403);

        $keys = $this->keys($data->branchId, Approval::DIRECT_PURCHASE, $data->idempotencyKey);
        $input = [
            'supplier_id' => $data->supplierId,
            'received_at' => $data->receivedAt,
            'reference' => $data->reference,
            'items' => $data->items,
        ];

        $existing = Approval::query()->where($keys)->first();
        if ($existing !== null) {
            return $this->confirmReplay($existing, $actor, $input);
        }

        $purchase = Purchase::query()
            ->where('branch_id', $data->branchId)
            ->where('idempotency_key', $data->idempotencyKey)
            ->first();

        if ($purchase !== null) {
            abort_unless($purchase->recorded_by === $actor->id, 409);

            return $purchase;
        }

        $prepared = $this->recordPurchase->prepare($actor, $data);
        $payload = [
            'input' => $input,
            'expected_units' => $prepared['units'],
            'supplier_name' => $prepared['supplier']->name,
            'total' => $prepared['total'],
            'lines' => array_map(fn (array $line): array => [
                'ingredient' => $line['ingredient']->name,
                'unit' => $line['unit_code'],
                'batch_code' => $line['batch_code'],
                'expires_on' => $line['expires_on'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
            ], $prepared['lines']),
        ];

        return $this->save($actor, $keys, $payload);
    }

    public function stock(
        User $actor,
        int $branchId,
        int $ingredientId,
        int $quantity,
        StockMovementType $type,
        string $reason,
        string $key,
    ): Approval {
        if (! $actor->isOwner() || ! $type->requiresOwner()) {
            throw new AuthorizationException;
        }

        if ($quantity === 0 || ($type !== StockMovementType::Adjustment && $quantity < 0)) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah pergerakan tidak sesuai dengan jenisnya.']);
        }

        $keys = $this->keys($branchId, Approval::STOCK_MOVEMENT, $key);
        $input = [
            'ingredient_id' => $ingredientId,
            'quantity' => $quantity,
            'type' => $type->value,
            'reason' => $reason,
        ];
        $existing = Approval::query()->where($keys)->first();
        if ($existing !== null) {
            return $this->confirmReplay($existing, $actor, $input);
        }

        $ingredient = Ingredient::query()->with('baseUnit')->findOrFail($ingredientId);
        $payload = [
            'input' => $input,
            'base_unit_id' => $ingredient->base_unit_id,
            'ingredient_name' => $ingredient->name,
            'unit' => $ingredient->baseUnit?->code,
            'type_label' => $type->label(),
        ];

        return $this->save($actor, $keys, $payload);
    }

    /** @return array{branch_id: int, kind: string, idempotency_key: string} */
    private function keys(int $branchId, string $kind, string $key): array
    {
        return ['branch_id' => $branchId, 'kind' => $kind, 'idempotency_key' => $key];
    }

    /**
     * @param  array{branch_id: int, kind: string, idempotency_key: string}  $keys
     * @param  array<string, mixed>  $payload
     */
    private function save(User $actor, array $keys, array $payload): Approval
    {
        return DB::transaction(function () use ($actor, $keys, $payload): Approval {
            $approval = Approval::query()->firstOrCreate($keys, [
                'requested_by' => $actor->id,
                'payload' => $payload,
                'status' => Approval::PENDING,
            ]);

            if ($approval->wasRecentlyCreated) {
                ($this->audit)($actor, 'approval.submitted', $approval, [], [
                    'kind' => $approval->kind,
                    'status' => $approval->status,
                ]);
            }

            return $this->confirmReplay($approval, $actor, $payload['input']);
        });
    }

    /** @param  array<string, mixed>  $input */
    private function confirmReplay(Approval $approval, User $actor, array $input): Approval
    {
        if ($approval->requested_by !== $actor->id || $approval->payload['input'] != $input) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Pengajuan ini sudah dikirim dengan data lain. Muat ulang formulir untuk membuat pengajuan baru.',
            ]);
        }

        return $approval;
    }
}

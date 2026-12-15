<?php

namespace App\Modules\Approvals\Actions;

use App\Models\User;
use App\Modules\Approvals\Models\Approval;
use App\Modules\Identity\Actions\WriteAuditLog;
use App\Modules\Inventory\Actions\RecordStockMovement;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Purchasing\Actions\RecordPurchase;
use App\Modules\Purchasing\Data\RecordPurchaseData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DecideApproval
{
    public function __construct(
        private readonly RecordPurchase $recordPurchase,
        private readonly RecordStockMovement $recordStockMovement,
        private readonly WriteAuditLog $audit,
    ) {}

    public function __invoke(User $owner, Approval $approval, ?string $rejectionReason = null): Approval
    {
        if (! $owner->isOwner()) {
            throw new AuthorizationException;
        }

        $decision = $rejectionReason === null ? Approval::APPROVED : Approval::REJECTED;

        return DB::transaction(function () use ($owner, $approval, $decision, $rejectionReason): Approval {
            $locked = Approval::query()->lockForUpdate()->findOrFail($approval->id);

            if ($locked->status === $decision) {
                return $locked;
            }

            if ($locked->status !== Approval::PENDING) {
                throw ValidationException::withMessages(['approval' => 'Pengajuan ini sudah diputuskan.']);
            }

            $resultId = $decision === Approval::APPROVED ? $this->apply($locked) : null;
            $locked->update([
                'status' => $decision,
                'result_id' => $resultId,
                'decided_by' => $owner->id,
                'decided_at' => now(),
                'decision_reason' => $rejectionReason,
            ]);

            ($this->audit)($owner, 'approval.'.$decision, $locked, ['status' => Approval::PENDING], [
                'status' => $decision,
                'kind' => $locked->kind,
                'result_id' => $resultId,
                'requested_by' => $locked->requested_by,
            ], $rejectionReason);

            return $locked;
        });
    }

    private function apply(Approval $approval): int
    {
        $requester = $approval->requester()->firstOrFail();
        $payload = $approval->payload;
        $input = $payload['input'];

        if ($approval->kind === Approval::DIRECT_PURCHASE) {
            return ($this->recordPurchase)($requester, new RecordPurchaseData(
                branchId: $approval->branch_id,
                supplierId: $input['supplier_id'],
                receivedAt: $input['received_at'],
                reference: $input['reference'],
                idempotencyKey: $approval->idempotency_key,
                items: $input['items'],
            ), $payload['expected_units'])->id;
        }

        // Allow ledger inserts to take the ingredient's foreign-key lock while waiting on its balance.
        $ingredient = Ingredient::query()->whereKey($input['ingredient_id'])->lock('for no key update')->firstOrFail();
        if ($ingredient->base_unit_id !== $payload['base_unit_id']) {
            throw ValidationException::withMessages([
                'approval' => 'Satuan bahan berubah. Tolak pengajuan ini dan buat pengajuan baru.',
            ]);
        }

        return ($this->recordStockMovement)(
            $requester,
            $approval->branch_id,
            $input['ingredient_id'],
            $input['quantity'],
            StockMovementType::from($input['type']),
            $input['reason'],
            Approval::class,
            $approval->id,
        )->id;
    }
}

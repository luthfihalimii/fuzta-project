<?php

namespace App\Modules\Approvals\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Approvals\Actions\DecideApproval;
use App\Modules\Approvals\Models\Approval;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->isOwner(), 403);

        $approvals = Approval::query()
            ->with(['branch:id,name', 'requester:id,name', 'decider:id,name'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [Approval::PENDING])
            ->latest('id')
            ->paginate(20)
            ->through(fn (Approval $approval): array => $this->present($approval));

        return Inertia::render('admin/approvals/Index', ['approvals' => $approvals]);
    }

    public function approve(Request $request, Approval $approval, DecideApproval $decide): RedirectResponse
    {
        $decide($request->user(), $approval);

        return back()->with('success', "Pengajuan #{$approval->id} disetujui.");
    }

    public function reject(Request $request, Approval $approval, DecideApproval $decide): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $decide($request->user(), $approval, $data['reason']);

        return back()->with('success', "Pengajuan #{$approval->id} ditolak.");
    }

    /** @return array<string, mixed> */
    private function present(Approval $approval): array
    {
        $payload = $approval->payload;
        $input = $payload['input'];

        return [
            'id' => $approval->id,
            'kind' => $approval->kind,
            'status' => $approval->status,
            'branch' => $approval->branch?->name,
            'requester' => $approval->requester?->name,
            'decider' => $approval->decider?->name,
            'created_at' => $approval->created_at?->toIso8601String(),
            'decided_at' => $approval->decided_at?->toIso8601String(),
            'decision_reason' => $approval->decision_reason,
            'result_id' => $approval->result_id,
            'details' => $approval->kind === Approval::DIRECT_PURCHASE
                ? [
                    'supplier' => $payload['supplier_name'],
                    'arrival' => $input['received_at'],
                    'reference' => $input['reference'],
                    'lines' => $payload['lines'],
                    'total' => $payload['total'],
                ]
                : [
                    'ingredient' => $payload['ingredient_name'],
                    'unit' => $payload['unit'],
                    'movement' => $payload['type_label'],
                    'quantity' => $input['quantity'],
                    'reason' => $input['reason'],
                ],
        ];
    }
}

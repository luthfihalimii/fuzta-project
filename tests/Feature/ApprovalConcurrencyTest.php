<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Approvals\Actions\DecideApproval;
use App\Modules\Approvals\Actions\SubmitApproval;
use App\Modules\Approvals\Models\Approval;
use App\Modules\Branches\Models\Branch;
use App\Modules\Inventory\Actions\RecordStockMovement;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Ingredient;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
use Throwable;

class ApprovalConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_concurrent_approval_retries_apply_manual_deduction_once(): void
    {
        $owner = User::factory()->owner()->create();
        $branch = Branch::factory()->create();
        $ingredient = Ingredient::factory()->create();

        app(RecordStockMovement::class)($owner, $branch->id, $ingredient->id, 100, StockMovementType::Opening, 'Saldo uji');
        $approval = app(SubmitApproval::class)->stock($owner, $branch->id, $ingredient->id, -40, StockMovementType::Adjustment, 'Koreksi uji', (string) Str::uuid());

        $children = [];
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $pid = pcntl_fork();

            if ($pid === 0) {
                try {
                    DB::purge();
                    DB::reconnect();

                    app(DecideApproval::class)(User::findOrFail($owner->id), Approval::findOrFail($approval->id));
                } catch (Throwable) {
                    exit(1);
                }

                exit(0);
            }

            $this->assertGreaterThan(0, $pid);
            $children[] = $pid;
        }

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            $this->assertSame(0, pcntl_wexitstatus($status));
        }

        $this->assertDatabaseHas('stock_balances', ['branch_id' => $branch->id, 'quantity' => 60]);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'approval.approved')->count());
        $this->assertSame(Approval::APPROVED, $approval->fresh()->status);
    }
}

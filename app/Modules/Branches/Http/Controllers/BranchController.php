<?php

namespace App\Modules\Branches\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Http\Requests\SaveBranchScheduleRequest;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Models\BranchSchedule;
use App\Modules\Identity\Actions\WriteAuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', Branch::class);

        $today = now('Asia/Jakarta')->toDateString();

        return Inertia::render('admin/branches/Index', [
            'scheduleDate' => $today,
            'branches' => Branch::query()
                ->withCount('users')
                ->with(['schedules' => fn ($query) => $query->where('date', '>=', $today)->orderBy('date')])
                ->orderBy('code')
                ->get()
                ->map(fn (Branch $branch) => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'code' => $branch->code,
                    'address' => $branch->address,
                    'phone' => $branch->phone,
                    'delivery_area_id' => $branch->delivery_area_id,
                    'cash_float' => $branch->cash_float,
                    'is_active' => $branch->is_active,
                    'opens_at' => $branch->opens_at,
                    'closes_at' => $branch->closes_at,
                    'users_count' => $branch->users_count,
                    'schedules' => $branch->schedules->map(fn (BranchSchedule $schedule) => [
                        'id' => $schedule->id,
                        ...$this->scheduleSnapshot($schedule),
                    ])->values(),
                ]),
        ]);
    }

    public function store(Request $request, WriteAuditLog $audit): RedirectResponse
    {
        $this->authorize('create', Branch::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', 'unique:branches,code'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'delivery_area_id' => ['nullable', 'string', 'max:64'],
            'cash_float' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'is_active' => ['sometimes', 'boolean'],
            'opens_at' => ['sometimes', 'date_format:H:i'],
            'closes_at' => ['sometimes', 'date_format:H:i'],
        ]);

        if (isset($data['delivery_area_id']) && $data['delivery_area_id'] === '') {
            $data['delivery_area_id'] = null;
        }

        if (($data['closes_at'] ?? '21:00') <= ($data['opens_at'] ?? '09:00')) {
            throw ValidationException::withMessages([
                'closes_at' => 'Jam tutup harus setelah jam buka.',
            ]);
        }

        $branch = DB::transaction(function () use ($data, $request, $audit) {
            $branch = Branch::create($data);

            $audit(
                $request->user(),
                'branch.created',
                $branch,
                [],
                $this->snapshot($branch),
            );

            return $branch;
        });

        return back()->with('success', "Cabang {$branch->name} berhasil ditambahkan.");
    }

    public function update(
        Request $request,
        Branch $branch,
        WriteAuditLog $audit,
    ): RedirectResponse {
        $this->authorize('update', $branch);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('branches', 'code')->ignore($branch->id),
            ],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'delivery_area_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'cash_float' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'is_active' => ['sometimes', 'boolean'],
            'opens_at' => ['sometimes', 'date_format:H:i'],
            'closes_at' => ['sometimes', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = $data['reason'] ?? null;

        unset($data['reason']);

        if (isset($data['delivery_area_id']) && $data['delivery_area_id'] === '') {
            $data['delivery_area_id'] = null;
        }

        if (($data['closes_at'] ?? $branch->closes_at) <= ($data['opens_at'] ?? $branch->opens_at)) {
            throw ValidationException::withMessages([
                'closes_at' => 'Jam tutup harus setelah jam buka.',
            ]);
        }

        DB::transaction(function () use ($branch, $data, $reason, $request, $audit) {
            $before = $this->snapshot($branch);

            $branch->fill($data);
            $branch->save();
            $branch->refresh();

            $audit(
                $request->user(),
                'branch.updated',
                $branch,
                $before,
                $this->snapshot($branch),
                $reason,
            );
        });

        return back()->with('success', 'Data cabang diperbarui.');
    }

    public function saveSchedule(SaveBranchScheduleRequest $request, Branch $branch, WriteAuditLog $audit): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $branch, $data, $audit): void {
            $branch = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            $schedule = $branch->schedules()->firstOrNew(['date' => $data['date']]);
            $before = $schedule->exists ? $this->scheduleSnapshot($schedule) : [];

            $schedule->fill([
                'is_closed' => $request->boolean('is_closed'),
                'opens_at' => $data['opens_at'] ?? null,
                'closes_at' => $data['closes_at'] ?? null,
            ])->save();

            $audit($request->user(), 'branch.schedule_saved', $schedule, $before, $this->scheduleSnapshot($schedule));
        });

        return back()->with('success', 'Jadwal cabang disimpan.');
    }

    public function deleteSchedule(Request $request, Branch $branch, BranchSchedule $schedule, WriteAuditLog $audit): RedirectResponse
    {
        $this->authorize('update', $branch);

        DB::transaction(function () use ($request, $branch, $schedule, $audit): void {
            $branch = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            $schedule = $branch->schedules()->findOrFail($schedule->id);
            $before = $this->scheduleSnapshot($schedule);
            $schedule->delete();

            $audit($request->user(), 'branch.schedule_removed', $schedule, $before, []);
        });

        return back()->with('success', 'Jadwal dihapus. Cabang kembali mengikuti jam harian pada tanggal itu.');
    }

    /** @return array<string, mixed> */
    private function scheduleSnapshot(BranchSchedule $schedule): array
    {
        return $schedule->only(['date', 'is_closed', 'opens_at', 'closes_at']);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Branch $branch): array
    {
        return [
            'name' => $branch->name,
            'code' => $branch->code,
            'address' => $branch->address,
            'phone' => $branch->phone,
            'delivery_area_id' => $branch->delivery_area_id,
            'cash_float' => $branch->cash_float,
            'is_active' => $branch->is_active,
            'opens_at' => $branch->opens_at,
            'closes_at' => $branch->closes_at,
        ];
    }
}

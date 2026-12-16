<?php

namespace App\Modules\Branches\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Support\OpeningHours;
use Illuminate\Http\JsonResponse;

class BranchApiController extends Controller
{
    public function index(): JsonResponse
    {
        $now = now('Asia/Jakarta');
        $branches = Branch::query()
            ->where('is_active', true)
            ->with(['schedules' => fn ($query) => $query->where('date', $now->toDateString())])
            ->orderBy('name')
            ->get()
            ->map(static fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'address' => $branch->address,
                'phone' => $branch->phone,
                ...OpeningHours::schedule($branch, $now),
                'supports_delivery' => $branch->delivery_area_id !== null,
            ])
            ->values()
            ->all();

        return response()->json(['branches' => $branches]);
    }
}

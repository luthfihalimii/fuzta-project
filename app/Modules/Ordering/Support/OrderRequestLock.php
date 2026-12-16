<?php

namespace App\Modules\Ordering\Support;

use Illuminate\Support\Facades\DB;

class OrderRequestLock
{
    public static function acquire(int $branchId, string $key): void
    {
        // A retry must see a committed order before deciding whether the branch is closed.
        DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["order:{$branchId}:{$key}"]);
    }
}

<?php

namespace App\Modules\Branches\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['date', 'is_closed', 'opens_at', 'closes_at'])]
class BranchSchedule extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_closed' => 'boolean'];
    }
}

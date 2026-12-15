<?php

namespace App\Modules\Branches\Models;

use App\Models\User;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'code', 'address', 'phone', 'cash_float', 'is_active', 'opens_at', 'closes_at', 'delivery_area_id'])]
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cash_float' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<BranchSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(BranchSchedule::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}

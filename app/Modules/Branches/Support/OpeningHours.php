<?php

namespace App\Modules\Branches\Support;

use App\Modules\Branches\Models\Branch;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class OpeningHours
{
    /**
     * Port dari resources/js/lib/opening-hours.ts: bandingkan H:i leksikografis
     * (zero-padded, sehingga aman), opens_at inklusif, closes_at eksklusif,
     * range terbalik (closes_at <= opens_at) selalu tutup (guard data kosongan/DB manual).
     */
    public static function isOpen(string $opensAt, string $closesAt, ?CarbonInterface $now = null): bool
    {
        $now ??= now('Asia/Jakarta');

        $current = $now->copy()->timezone('Asia/Jakarta')->format('H:i');

        return $closesAt > $opensAt && $current >= $opensAt && $current < $closesAt;
    }

    /** @return array{opens_at: string, closes_at: string, is_open: bool, is_closed_all_day: bool} */
    public static function schedule(Branch $branch, ?CarbonInterface $now = null): array
    {
        $localNow = ($now ?? now())->copy()->timezone('Asia/Jakarta');
        $date = $localNow->toDateString();
        $override = $branch->relationLoaded('schedules')
            ? $branch->schedules->firstWhere('date', $date)
            : $branch->schedules()->where('date', $date)->first();
        $opensAt = $override->opens_at ?? $branch->opens_at;
        $closesAt = $override->closes_at ?? $branch->closes_at;
        $closed = $override->is_closed ?? false;

        return [
            'opens_at' => $opensAt,
            'closes_at' => $closesAt,
            'is_open' => $branch->is_active && ! $closed && self::isOpen($opensAt, $closesAt, $localNow),
            'is_closed_all_day' => $closed,
        ];
    }

    public static function ensureOrderable(?Branch $branch): Branch
    {
        if ($branch === null || ! $branch->is_active) {
            throw ValidationException::withMessages(['branch_id' => 'Cabang tidak aktif.']);
        }

        if (! self::schedule($branch)['is_open']) {
            throw ValidationException::withMessages(['branch_id' => 'Cabang sedang tutup.']);
        }

        return $branch;
    }
}

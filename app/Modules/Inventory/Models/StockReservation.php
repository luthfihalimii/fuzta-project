<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Ordering\Models\Order;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['order_id', 'stock_balance_id', 'quantity'])]
class StockReservation extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public static function releaseFor(Order $order): void
    {
        self::query()->where('order_id', $order->id)->whereNull('released_at')
            ->update(['released_at' => now()]);
    }
}

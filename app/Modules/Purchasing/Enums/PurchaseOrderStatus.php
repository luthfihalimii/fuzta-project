<?php

namespace App\Modules\Purchasing\Enums;

enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case Approved = 'approved';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Approved => 'Disetujui',
            self::PartiallyReceived => 'Diterima sebagian',
            self::Received => 'Diterima penuh',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function canReceive(): bool
    {
        return $this === self::Approved || $this === self::PartiallyReceived;
    }
}

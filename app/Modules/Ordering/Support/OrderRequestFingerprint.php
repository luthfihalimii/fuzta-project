<?php

namespace App\Modules\Ordering\Support;

use App\Modules\Customers\Support\PhoneNumber;
use App\Modules\Ordering\Data\CreateOrderData;
use App\Modules\Ordering\Data\CustomerOrderData;

final class OrderRequestFingerprint
{
    public static function forPos(CreateOrderData $data): string
    {
        return self::hash([
            $data->channel->value,
            $data->tableNumber,
            $data->customerName,
            $data->note,
            self::items($data->items),
        ]);
    }

    public static function forCustomer(CustomerOrderData $data): string
    {
        return self::hash([
            $data->fulfillment,
            // Kontak akun berasal dari profil dan bisa berubah di antara percobaan.
            $data->customerId === null ? $data->customerName : null,
            $data->customerId === null ? PhoneNumber::normalize($data->customerPhone) : null,
            $data->note,
            $data->deliveryAddress,
            $data->deliveryAreaId,
            $data->courierName,
            $data->courierService,
            self::items($data->items),
        ]);
    }

    /**
     * @param  list<array{product_id: int, variant_id?: ?int, modifier_ids?: list<int>, quantity: int, note?: ?string}>  $items
     * @return list<array{int, ?int, list<int>, int, ?string}>
     */
    private static function items(array $items): array
    {
        return array_map(static function (array $item): array {
            $modifiers = array_map(intval(...), $item['modifier_ids'] ?? []);
            sort($modifiers);

            return [
                (int) $item['product_id'],
                isset($item['variant_id']) ? (int) $item['variant_id'] : null,
                $modifiers,
                (int) $item['quantity'],
                $item['note'] ?? null,
            ];
        }, $items);
    }

    /** @param list<mixed> $values */
    private static function hash(array $values): string
    {
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
}

<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes\DateRange;

use Devawbrentbk\RentalsBookings\Contracts\BookingOrderPersistenceInterface;

if (! defined('ABSPATH')) {
    exit;
}

final class DateRangeOrderPersistence implements BookingOrderPersistenceInterface
{
    /** @param string[] $meta_keys */
    public function __construct(private readonly array $meta_keys)
    {
    }

    public function persist(\WC_Order_Item_Product $item, string $cart_item_key, array $values, \WC_Order $order, array $payload): void
    {
        foreach ($this->meta_keys as $meta_key) {
            if (array_key_exists($meta_key, $payload)) {
                $item->add_meta_data($meta_key, $payload[$meta_key], true);
            }
        }

        do_action(
            'devawbrentbk_booking_order_item_created',
            $item,
            $cart_item_key,
            $values,
            $order,
            $payload
        );
    }

    public function metaKeys(): array
    {
        return $this->meta_keys;
    }
}

<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

interface BookingOrderPersistenceInterface
{
    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $payload
     */
    public function persist(\WC_Order_Item_Product $item, string $cart_item_key, array $values, \WC_Order $order, array $payload): void;

    /**
     * @return string[]
     */
    public function metaKeys(): array;
}

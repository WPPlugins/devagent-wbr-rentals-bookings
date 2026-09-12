<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

interface BookingItemPresenterInterface
{
    /**
     * @param array<string, mixed> $payload
     * @return array<int, array{name:string,value:string,display:string}>
     */
    public function cartRows(array $payload): array;

    /**
     * @return array<int, array{name:string,value:string,display:string}>
     */
    public function orderRows(\WC_Order_Item_Product $item): array;

    /**
     * @param array<string, mixed> $payload
     */
    public function summary(array $payload): string;
}

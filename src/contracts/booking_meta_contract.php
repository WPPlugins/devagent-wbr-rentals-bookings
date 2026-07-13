<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingMetaContract
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'storage' => 'woocommerce_order_item_meta',
            'filter' => 'devawbrentbk_booking_meta_payload',
            'meta_keys' => [
                '_devawbrentbk_start_date' => [
                    'required' => true,
                    'type' => 'string',
                    'format' => 'Y-m-d',
                ],
                '_devawbrentbk_end_date' => [
                    'required' => true,
                    'type' => 'string',
                    'format' => 'Y-m-d',
                ],
                '_devawbrentbk_billing_mode' => [
                    'required' => true,
                    'type' => 'string',
                    'allowed' => ['day', 'night'],
                ],
                '_devawbrentbk_units' => [
                    'required' => true,
                    'type' => 'int',
                    'minimum' => 1,
                ],
            ],
            'surfaces' => [
                'cart',
                'checkout',
                'emails',
                'admin_order',
            ],
        ];
    }
}

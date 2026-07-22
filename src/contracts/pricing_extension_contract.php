<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

final class PricingExtensionContract
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'filter' => [
                'name' => 'devawbrentbk_pricing_calculate',
                'arguments' => [
                    'calculated' => 'float: base price multiplied by booking units before add-ons',
                    'base_price' => 'float: price for one temporal unit',
                    'units' => 'int: number of days or nights',
                    'context' => 'array: stable booking and cart context',
                ],
                'return' => 'Complete reservation price for one product unit. Negative values are normalized to zero.',
            ],
            'action' => [
                'name' => 'devawbrentbk_pricing_calculated',
                'timing' => 'After filtering and non-negative normalization.',
            ],
            'context' => [
                'cart_item_key' => 'string',
                'product_id' => 'int',
                'variation_id' => 'int',
                'booking_payload' => 'array',
                'cart_item' => 'array',
                'quantity' => 'int',
            ],
            'booking_payload' => [
                '_devawbrentbk_start_date' => 'string:Y-m-d',
                '_devawbrentbk_end_date' => 'string:Y-m-d',
                '_devawbrentbk_billing_mode' => 'day|night',
                '_devawbrentbk_units' => 'int',
            ],
            'quantity_semantics' => 'WooCommerce applies line quantity after this per-unit reservation price is set.',
        ];
    }
}

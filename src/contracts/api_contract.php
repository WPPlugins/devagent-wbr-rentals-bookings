<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

final class ApiContract
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'namespace' => 'devawbrentbk/v1',
            'route' => '/availability',
            'method' => 'GET',
            'public' => true,
            'permission_callback' => '__return_true',
            'light_rate_limit' => [
                'enabled' => true,
                'strategy' => 'lightweight',
                'window_seconds' => MINUTE_IN_SECONDS,
                'max_hits' => 60,
            ],
            'params' => [
                'product_id' => [
                    'type' => 'integer',
                    'required' => true,
                    'minimum' => 1,
                ],
                'variation_id' => [
                    'type' => 'integer',
                    'required' => false,
                    'minimum' => 0,
                    'default' => 0,
                ],
                'range_start' => [
                    'type' => 'string',
                    'required' => true,
                    'format' => 'Y-m-d',
                ],
                'range_end' => [
                    'type' => 'string',
                    'required' => true,
                    'format' => 'Y-m-d',
                    'minimum_relation' => '>= range_start',
                ],
                'quantity' => [
                    'type' => 'integer',
                    'required' => false,
                    'minimum' => 1,
                    'default' => 1,
                ],
            ],
            'response' => [
                'success' => 'boolean',
                'data' => [
                    'product_id' => 'integer',
                    'variation_id' => 'integer',
                    'billing_mode' => 'string',
                    'range_start' => 'string',
                    'range_end' => 'string',
                    'days' => [
                        [
                            'date' => 'string',
                            'status' => 'available|blocked|limited',
                            'available_qty' => 'integer|null',
                            'reason_codes' => 'string[]',
                        ],
                    ],
                    'selection' => [
                        'valid' => 'boolean',
                        'units' => 'integer|null',
                        'blocked_reasons' => 'string[]',
                    ],
                ],
                'errors' => 'string[]',
            ],
        ];
    }
}

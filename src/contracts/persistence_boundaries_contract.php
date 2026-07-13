<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

final class PersistenceBoundariesContract
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'custom_tables' => false,
            'booking_cpt' => false,
            'bookings_source' => 'orders_and_line_items',
            'blackouts_storage' => [
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Contract documentation only; this is not a database query argument.
                'meta_key' => '_devawbrentbk_blackouts',
                'type' => 'single_serialized_meta',
            ],
            'orders_access' => [
                'hpos_safe' => true,
                'direct_posts_queries_for_orders' => false,
                'direct_postmeta_queries_for_orders' => false,
                'use_native_woocommerce_apis' => true,
            ],
            'multisite' => [
                'settings_scope' => 'per_site',
            ],
        ];
    }
}

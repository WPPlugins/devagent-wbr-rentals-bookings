<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

final class AvailabilityDomainContract
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'timezone_source' => 'wp_timezone()',
            'date_format' => 'Y-m-d',
            'billing_modes' => [
                'day' => [
                    'allows_same_day' => true,
                    'requires_start_before_end' => false,
                    'range_inclusive' => true,
                    'units_formula' => 'diff_days(start,end)+1',
                    'occupied_days' => '[start...end]',
                ],
                'night' => [
                    'allows_same_day' => false,
                    'requires_start_before_end' => true,
                    'range_inclusive' => false,
                    'units_formula' => 'diff_days(start,end)',
                    'occupied_days' => '[start...(end-1 day)]',
                ],
            ],
            'product_settings' => [
                'min_units' => ['type' => 'int', 'minimum' => 1],
                'capacity_per_day' => ['type' => 'int', 'minimum' => 1],
            ],
            'blackouts' => [
                'storage_meta_key' => '_devawbrentbk_blackouts',
                'ui_model' => 'calendar_inline_day_rules',
                'entry_types' => ['block', 'capacity_override'],
                'capacity_override_allows_zero' => true,
                'merge_strategy' => [
                    'parent_first' => true,
                    'variation_overrides_same_date' => true,
                    'result' => 'merged_by_date',
                ],
            ],
            'inheritance' => [
                'variation_empty_value_inherits_parent' => true,
                'availability_scope_for_variation_purchase' => 'variation_id',
            ],
            'blocked_order_statuses' => [
                'default' => ['wc-processing', 'wc-on-hold', 'wc-completed'],
                'filter' => 'devawbrentbk_blocked_order_statuses',
                'settings_ui_exists' => true,
                'settings_default_checked' => ['wc-completed'],
            ],
        ];
    }
}

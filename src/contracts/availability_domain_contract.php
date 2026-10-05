<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AvailabilityDomainContract {

	/**
	 * @return array<string, mixed>
	 */
	public static function definition(): array {
		return array(
			'timezone_source'        => 'wp_timezone()',
			'date_format'            => 'Y-m-d',
			'billing_modes'          => array(
				'day'   => array(
					'allows_same_day'           => true,
					'requires_start_before_end' => false,
					'range_inclusive'           => true,
					'units_formula'             => 'diff_days(start,end)+1',
					'occupied_days'             => '[start...end]',
				),
				'night' => array(
					'allows_same_day'           => false,
					'requires_start_before_end' => true,
					'range_inclusive'           => false,
					'units_formula'             => 'diff_days(start,end)',
					'occupied_days'             => '[start...(end-1 day)]',
				),
			),
			'product_settings'       => array(
				'min_units'        => array(
					'type'    => 'int',
					'minimum' => 1,
				),
				'capacity_per_day' => array(
					'type'    => 'int',
					'minimum' => 1,
				),
			),
			'blackouts'              => array(
				'storage_meta_key'              => '_devawbrentbk_blackouts',
				'ui_model'                      => 'calendar_inline_day_rules',
				'entry_types'                   => array( 'block', 'capacity_override' ),
				'capacity_override_allows_zero' => true,
				'merge_strategy'                => array(
					'parent_first'                  => true,
					'variation_overrides_same_date' => true,
					'result'                        => 'merged_by_date',
				),
			),
			'inheritance'            => array(
				'variation_empty_value_inherits_parent' => true,
				'availability_scope_for_variation_purchase' => 'variation_id',
			),
			'blocked_order_statuses' => array(
				'default'                  => array( 'wc-processing', 'wc-on-hold', 'wc-completed' ),
				'filter'                   => 'devawbrentbk_blocked_order_statuses',
				'settings_ui_exists'       => true,
				'settings_default_checked' => array( 'wc-completed' ),
			),
		);
	}
}

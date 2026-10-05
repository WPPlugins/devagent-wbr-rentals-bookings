<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ApiContract {

	/**
	 * @return array<string, mixed>
	 */
	public static function definition(): array {
		return array(
			'namespace'           => 'devawbrentbk/v1',
			'route'               => '/availability',
			'method'              => 'GET',
			'public'              => true,
			'permission_callback' => '__return_true',
			'light_rate_limit'    => array(
				'enabled'        => true,
				'strategy'       => 'lightweight',
				'window_seconds' => MINUTE_IN_SECONDS,
				'max_hits'       => 60,
			),
			'params'              => array(
				'product_id'   => array(
					'type'     => 'integer',
					'required' => true,
					'minimum'  => 1,
				),
				'variation_id' => array(
					'type'     => 'integer',
					'required' => false,
					'minimum'  => 0,
					'default'  => 0,
				),
				'range_start'  => array(
					'type'     => 'string',
					'required' => true,
					'format'   => 'Y-m-d',
				),
				'range_end'    => array(
					'type'             => 'string',
					'required'         => true,
					'format'           => 'Y-m-d',
					'minimum_relation' => '>= range_start',
				),
				'quantity'     => array(
					'type'     => 'integer',
					'required' => false,
					'minimum'  => 1,
					'default'  => 1,
				),
			),
			'response'            => array(
				'success' => 'boolean',
				'data'    => array(
					'product_id'   => 'integer',
					'variation_id' => 'integer',
					'billing_mode' => 'string',
					'range_start'  => 'string',
					'range_end'    => 'string',
					'days'         => array(
						array(
							'date'          => 'string',
							'status'        => 'available|blocked|limited',
							'available_qty' => 'integer|null',
							'reason_codes'  => 'string[]',
						),
					),
					'selection'    => array(
						'valid'           => 'boolean',
						'units'           => 'integer|null',
						'blocked_reasons' => 'string[]',
					),
				),
				'errors'  => 'string[]',
			),
		);
	}
}

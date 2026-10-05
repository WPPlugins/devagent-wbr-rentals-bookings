<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BookingMetaContract {

	/**
	 * @return array<string, mixed>
	 */
	public static function definition(): array {
		return array(
			'storage'   => 'woocommerce_order_item_meta',
			'filter'    => 'devawbrentbk_booking_meta_payload',
			'meta_keys' => array(
				'_devawbrentbk_start_date'   => array(
					'required' => true,
					'type'     => 'string',
					'format'   => 'Y-m-d',
				),
				'_devawbrentbk_end_date'     => array(
					'required' => true,
					'type'     => 'string',
					'format'   => 'Y-m-d',
				),
				'_devawbrentbk_billing_mode' => array(
					'required' => true,
					'type'     => 'string',
					'allowed'  => array( 'day', 'night' ),
				),
				'_devawbrentbk_units'        => array(
					'required' => true,
					'type'     => 'int',
					'minimum'  => 1,
				),
			),
			'surfaces'  => array(
				'cart',
				'checkout',
				'emails',
				'admin_order',
			),
		);
	}
}

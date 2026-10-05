<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BookingModeCartContract {

	public const MODE_KEY               = 'devawbrentbk_booking_mode';
	public const CUSTOM_PAYLOAD_KEY     = 'devawbrentbk_booking_mode_payload';
	public const SUMMARY_KEY            = 'devawbrentbk_booking_summary';
	public const HASH_KEY               = 'devawbrentbk_booking_hash';
	public const BASE_PRICE_KEY         = 'devawbrentbk_booking_base_price';
	public const DATE_RANGE_PAYLOAD_KEY = 'devawbrentbk_booking';
	public const ORDER_MODE_META_KEY    = '_devawbrentbk_booking_mode';
}

<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

use Devawbrentbk\RentalsBookings\BookingModes\BookingModeResolution;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface BookingModeResolverInterface {

	public function resolve( int $product_id, int $variation_id = 0 ): BookingModeResolution;
}

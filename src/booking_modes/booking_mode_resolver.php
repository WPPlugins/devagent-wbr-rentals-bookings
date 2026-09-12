<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes;

use Devawbrentbk\RentalsBookings\Contracts\BookingModeAssignmentInterface;
use Devawbrentbk\RentalsBookings\Contracts\BookingModeResolverInterface;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingModeResolver implements BookingModeResolverInterface
{
    public const DEFAULT_MODE = 'date_range';

    public function __construct(
        private readonly BookingModeAssignmentInterface $assignment,
        private readonly BookingModeRegistry $registry
    ) {
    }

    public function resolve(int $product_id, int $variation_id = 0): BookingModeResolution
    {
        $assigned = $this->assignment->assignedMode($product_id, $variation_id);
        $mode = $assigned ?? self::DEFAULT_MODE;

        return new BookingModeResolution(
            $mode,
            $assigned !== null,
            $this->registry->has($mode)
        );
    }
}

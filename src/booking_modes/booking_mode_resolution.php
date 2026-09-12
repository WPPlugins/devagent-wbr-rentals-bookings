<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingModeResolution
{
    public function __construct(
        private readonly string $booking_mode,
        private readonly bool $explicit_assignment,
        private readonly bool $available
    ) {
    }

    public function bookingMode(): string
    {
        return $this->booking_mode;
    }

    public function hasExplicitAssignment(): bool
    {
        return $this->explicit_assignment;
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }
}

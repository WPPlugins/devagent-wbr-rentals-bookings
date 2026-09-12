<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

interface BookingModeAssignmentInterface
{
    public function assignedMode(int $product_id, int $variation_id = 0): ?string;

    public function assign(int $entity_id, string $booking_mode): bool;

    public function clear(int $entity_id): void;
}

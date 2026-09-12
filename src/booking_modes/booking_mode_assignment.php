<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes;

use Devawbrentbk\RentalsBookings\Contracts\BookingModeAssignmentInterface;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingModeAssignment implements BookingModeAssignmentInterface
{
    public const META_KEY = '_devawbrentbk_booking_mode';

    public function assignedMode(int $product_id, int $variation_id = 0): ?string
    {
        if ($variation_id > 0) {
            $mode = $this->storedMode($variation_id);
            if ($mode !== null) {
                return $mode;
            }
        }

        return $product_id > 0 ? $this->storedMode($product_id) : null;
    }

    public function assign(int $entity_id, string $booking_mode): bool
    {
        if ($entity_id <= 0 || $booking_mode !== sanitize_key($booking_mode) || ! BookingModeRegistry::isValidId($booking_mode)) {
            return false;
        }

        if ((string) get_post_meta($entity_id, self::META_KEY, true) === $booking_mode) {
            return true;
        }

        return false !== update_post_meta($entity_id, self::META_KEY, $booking_mode);
    }

    public function clear(int $entity_id): void
    {
        if ($entity_id > 0) {
            delete_post_meta($entity_id, self::META_KEY);
        }
    }

    private function storedMode(int $entity_id): ?string
    {
        $raw = get_post_meta($entity_id, self::META_KEY, true);
        if (! is_scalar($raw) || trim((string) $raw) === '') {
            return null;
        }

        $mode = sanitize_key((string) $raw);

        return $mode !== '' ? $mode : 'invalid_mode';
    }
}

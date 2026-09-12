<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingModeRegistry
{
    /** @var array<string, BookingModeDefinition> */
    private array $definitions = [];

    public function register(string $booking_mode, BookingModeDefinition $definition): bool
    {
        if ($booking_mode !== sanitize_key($booking_mode) || ! self::isValidId($booking_mode) || $definition->id() !== $booking_mode || isset($this->definitions[$booking_mode])) {
            return false;
        }

        $this->definitions[$booking_mode] = $definition;

        return true;
    }

    public function replace(string $booking_mode, BookingModeDefinition $definition): bool
    {
        if ($booking_mode !== sanitize_key($booking_mode) || ! self::isValidId($booking_mode) || $definition->id() !== $booking_mode || ! isset($this->definitions[$booking_mode])) {
            return false;
        }

        $this->definitions[$booking_mode] = $definition;

        return true;
    }

    public function has(string $booking_mode): bool
    {
        return self::isValidId($booking_mode) && isset($this->definitions[$booking_mode]);
    }

    public function get(string $booking_mode): ?BookingModeDefinition
    {
        return self::isValidId($booking_mode) ? ($this->definitions[$booking_mode] ?? null) : null;
    }

    /** @return array<string, BookingModeDefinition> */
    public function all(): array
    {
        return $this->definitions;
    }

    public static function isValidId(string $booking_mode): bool
    {
        return preg_match('/^[a-z][a-z0-9_]{1,63}$/', $booking_mode) === 1;
    }
}

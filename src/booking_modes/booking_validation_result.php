<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingValidationResult
{
    /**
     * @param string[] $errors
     * @param array<string, mixed> $normalized_data
     */
    public function __construct(
        private readonly bool $valid,
        private readonly array $errors,
        private readonly array $normalized_data,
        private readonly string $booking_mode
    ) {
    }

    /**
     * @param array<string, mixed> $normalized_data
     */
    public static function valid(string $booking_mode, array $normalized_data): self
    {
        return new self(true, [], $normalized_data, sanitize_key($booking_mode));
    }

    /**
     * @param string[] $errors
     */
    public static function invalid(string $booking_mode, array $errors): self
    {
        $normalized_errors = [];
        foreach ($errors as $error) {
            if (! is_scalar($error)) {
                continue;
            }

            $message = sanitize_text_field((string) $error);
            if ($message !== '') {
                $normalized_errors[] = $message;
            }
        }

        return new self(false, $normalized_errors, [], sanitize_key($booking_mode));
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    /** @return string[] */
    public function errors(): array
    {
        return $this->errors;
    }

    /** @return array<string, mixed> */
    public function normalizedData(): array
    {
        return $this->normalized_data;
    }

    public function bookingMode(): string
    {
        return $this->booking_mode;
    }
}

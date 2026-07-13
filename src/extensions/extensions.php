<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Extensions;

if (! defined('ABSPATH')) {
    exit;
}

final class Extensions
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        $extensions = apply_filters('devawbrentbk_extensions', []);

        if (! is_array($extensions)) {
            return [];
        }

        return array_values(
            array_filter(
                $extensions,
                static fn ($extension): bool => is_array($extension)
            )
        );
    }
}

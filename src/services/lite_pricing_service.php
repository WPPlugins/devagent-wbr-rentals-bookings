<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Services;

use Devawbrentbk\RentalsBookings\Contracts\PricingServiceInterface;

if (! defined('ABSPATH')) {
    exit;
}

final class LitePricingService implements PricingServiceInterface
{
    /**
     * @param array<string, mixed> $context
     */
    public function calculate(float $base_price, int $units, array $context = []): float
    {
        $units = max(1, $units);
        $calculated = $base_price * $units;

        $filtered = apply_filters('devawbrentbk_pricing_calculate', $calculated, $base_price, $units, $context);
        $calculated = max(0.0, (float) $filtered);

        do_action('devawbrentbk_pricing_calculated', $calculated, $base_price, $units, $context);

        return $calculated;
    }
}

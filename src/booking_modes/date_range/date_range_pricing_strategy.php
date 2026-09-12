<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes\DateRange;

use Devawbrentbk\RentalsBookings\Contracts\BookingPricingStrategyInterface;
use Devawbrentbk\RentalsBookings\Contracts\PricingServiceInterface;

if (! defined('ABSPATH')) {
    exit;
}

final class DateRangePricingStrategy implements BookingPricingStrategyInterface
{
    public function __construct(private readonly PricingServiceInterface $pricing_service)
    {
    }

    public function calculate(float $base_price, array $context): float
    {
        $payload = isset($context['booking_payload']) && is_array($context['booking_payload'])
            ? $context['booking_payload']
            : [];
        $units = max(1, absint($payload['_devawbrentbk_units'] ?? 1));

        return $this->pricing_service->calculate($base_price, $units, $context);
    }
}

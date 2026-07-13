<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

interface PricingServiceInterface
{
    /**
     * @param array<string, mixed> $context
     */
    public function calculate(float $base_price, int $units, array $context = []): float;
}

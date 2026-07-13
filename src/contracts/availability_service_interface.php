<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

interface AvailabilityServiceInterface
{
    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function getAvailability(array $query): array;

    public function invalidateForProduct(int $product_id, int $variation_id = 0): void;

    public function invalidateAll(): void;
}

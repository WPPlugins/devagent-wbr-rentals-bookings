<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

use Devawbrentbk\RentalsBookings\BookingModes\BookingValidationResult;

if (! defined('ABSPATH')) {
    exit;
}

interface BookingRequestHandlerInterface
{
    public function containsRequestData(): bool;

    public function validateRequest(int $product_id, int $variation_id, int $quantity): BookingValidationResult;

    /**
     * @param array<string, mixed> $cart_item
     */
    public function revalidateCartItem(int $product_id, int $variation_id, int $quantity, array $cart_item): BookingValidationResult;

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(BookingValidationResult $result): array;
}

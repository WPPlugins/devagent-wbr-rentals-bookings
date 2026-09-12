<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes;

use Devawbrentbk\RentalsBookings\Contracts\BookingFrontendRendererInterface;

if (! defined('ABSPATH')) {
    exit;
}

final class UnavailableBookingFrontendRenderer implements BookingFrontendRendererInterface
{
    public function __construct(private readonly string $booking_mode)
    {
    }

    public function registerAssets(): void
    {
    }

    public function render(int $product_id, bool $requires_variation): void
    {
        echo '<div class="devawbrentbk-booking-surface devawbrentbk-booking-surface--unavailable" data-devawbrentbk-product-id="' . esc_attr((string) $product_id) . '" data-devawbrentbk-requires-variation="' . esc_attr($requires_variation ? 'yes' : 'no') . '" data-devawbrentbk-booking-mode="' . esc_attr($this->booking_mode) . '">';
        echo '<p class="woocommerce-info devawbrentbk-booking-unavailable">' . esc_html__('The booking configuration for this product is currently unavailable. Please contact the store before trying again.', 'devagent-wbr-rentals-bookings') . '</p>';
        echo '</div>';
    }
}

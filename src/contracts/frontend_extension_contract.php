<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

final class FrontendExtensionContract
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'php_hook' => [
                'name' => 'devawbrentbk_frontend_booking_surface_after',
                'arguments' => ['product_id', 'requires_variation'],
                'location' => 'Inside .devawbrentbk-booking-surface after selection and feedback.',
            ],
            'javascript_event' => [
                'name' => 'devawbrentbk_booking_selection_changed',
                'target' => '.devawbrentbk-booking-surface',
                'bubbles' => true,
                'detail' => [
                    'productId' => 'int',
                    'variationId' => 'int',
                    'startDate' => 'string',
                    'endDate' => 'string',
                    'billingMode' => 'day|night',
                    'units' => 'int|null',
                    'quantity' => 'int',
                    'valid' => 'bool',
                    'source' => 'init|dates|variation|quantity|clear',
                ],
            ],
            'neutral_javascript_event' => [
                'name' => 'devawbrentbk_booking_context_changed',
                'target' => '.devawbrentbk-booking-surface',
                'bubbles' => true,
                'detail' => [
                    'bookingMode' => 'string',
                    'productId' => 'int',
                    'variationId' => 'int',
                    'quantity' => 'int',
                    'valid' => 'bool',
                    'source' => 'string',
                    'payload' => 'array|object: mode-owned safe public data',
                ],
            ],
            'stable_markup' => [
                '.devawbrentbk-booking-surface',
                'data-devawbrentbk-product-id',
                'data-devawbrentbk-requires-variation',
                'data-devawbrentbk-booking-mode',
                '[data-devawbrentbk-calendar]',
                '[data-devawbrentbk-selection]',
                '[data-devawbrentbk-feedback]',
                'input[name="devawbrentbk_start_date"]',
                'input[name="devawbrentbk_end_date"]',
                'input[name="devawbrentbk_variation_id"]',
                'window.devawbrentbkBooking',
            ],
        ];
    }
}

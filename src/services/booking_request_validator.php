<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Services;

use Devawbrentbk\RentalsBookings\Contracts\AvailabilityServiceInterface;
use Devawbrentbk\RentalsBookings\Domain\BookingDateRange;
use Devawbrentbk\RentalsBookings\Domain\EffectiveAvailabilitySettingsResolver;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingRequestValidator
{
    public function __construct(
        private EffectiveAvailabilitySettingsResolver $settingsResolver,
        private AvailabilityServiceInterface $availabilityService
    ) {
    }

    /**
     * @param array<string, mixed> $request
     * @return array{valid:bool,errors:string[],data?:array<string,mixed>}
     */
    public function validate(array $request): array
    {
        $productId = isset($request['product_id']) ? absint($request['product_id']) : 0;
        $variationId = isset($request['variation_id']) ? absint($request['variation_id']) : 0;
        $quantity = max(1, isset($request['quantity']) ? absint($request['quantity']) : 1);
        $startDate = isset($request['start_date']) ? sanitize_text_field((string) $request['start_date']) : '';
        $endDate = isset($request['end_date']) ? sanitize_text_field((string) $request['end_date']) : '';

        if ($productId <= 0) {
            return $this->invalid(__('A valid product is required for booking.', 'devagent-wbr-rentals-bookings'));
        }

        $product = wc_get_product($variationId > 0 ? $variationId : $productId);
        if (! $product instanceof \WC_Product) {
            return $this->invalid(__('The selected product could not be loaded.', 'devagent-wbr-rentals-bookings'));
        }

        if (! $this->isBookingEnabled($productId, $variationId)) {
            return $this->invalid(__('Booking is not enabled for this product.', 'devagent-wbr-rentals-bookings'));
        }

        if (! $this->isValidDate($startDate) || ! $this->isValidDate($endDate)) {
            return $this->invalid(__('Booking dates must use the YYYY-MM-DD format.', 'devagent-wbr-rentals-bookings'));
        }

        $settings = $this->settingsResolver->resolve($productId, $variationId);
        $billingMode = (string) $settings['billing_mode'];

        try {
            $range = BookingDateRange::fromStrings($startDate, $endDate, $billingMode);
        } catch (\InvalidArgumentException $exception) {
            return $this->invalid($this->normalizeRangeError($exception->getMessage(), $billingMode));
        }

        if ($range->units() < (int) $settings['min_units']) {
            return $this->invalid(
                sprintf(
                    /* translators: %d: minimum booking units */
                    __('This booking requires at least %d units.', 'devagent-wbr-rentals-bookings'),
                    (int) $settings['min_units']
                )
            );
        }

        try {
            $availability = $this->availabilityService->getAvailability([
                'product_id' => $productId,
                'variation_id' => $variationId,
                'range_start' => $range->startDate(),
                'range_end' => $range->endDate(),
                'quantity' => $quantity,
            ]);
        } catch (\Throwable) {
            return $this->invalid(__('Availability could not be verified for the selected dates.', 'devagent-wbr-rentals-bookings'));
        }

        $selection = isset($availability['selection']) && is_array($availability['selection'])
            ? $availability['selection']
            : [];

        if (empty($selection['valid'])) {
            $availableQuantity = $this->availableQuantityForRange($availability, $range);
            if ($availableQuantity !== null && $availableQuantity >= 0 && $quantity > $availableQuantity) {
                return $this->invalid(
                    sprintf(
                        /* translators: %d: available booking quantity */
                        __('Selected quantity exceeds the remaining availability for the selected dates. Available: %d.', 'devagent-wbr-rentals-bookings'),
                        $availableQuantity
                    )
                );
            }

            return $this->invalid($this->reasonMessage($selection['blocked_reasons'] ?? []));
        }

        return [
            'valid' => true,
            'errors' => [],
            'data' => [
                'product_id' => $productId,
                'variation_id' => $variationId,
                'quantity' => $quantity,
                'start_date' => $range->startDate(),
                'end_date' => $range->endDate(),
                'billing_mode' => $range->billingMode(),
                'units' => $range->units(),
                'effective_settings' => $settings,
                'availability' => $availability,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $availability
     */
    private function availableQuantityForRange(array $availability, BookingDateRange $range): ?int
    {
        $days = isset($availability['days']) && is_array($availability['days']) ? $availability['days'] : [];
        if ($days === []) {
            return null;
        }

        $occupiedDates = $range->occupiedDates();
        if ($occupiedDates === []) {
            return null;
        }

        $byDate = [];
        foreach ($days as $day) {
            if (! is_array($day) || empty($day['date']) || ! is_string($day['date'])) {
                continue;
            }

            $byDate[$day['date']] = $day;
        }

        $minAvailable = null;
        foreach ($occupiedDates as $date) {
            if (! isset($byDate[$date]) || ! is_array($byDate[$date])) {
                continue;
            }

            $raw = $byDate[$date]['available_qty'] ?? null;
            if ($raw === null || $raw === '') {
                continue;
            }

            $available = max(0, (int) $raw);
            $minAvailable = $minAvailable === null ? $available : min($minAvailable, $available);
        }

        return $minAvailable;
    }
    private function isBookingEnabled(int $productId, int $variationId): bool
    {
        $product = wc_get_product($productId);
        if ($product instanceof \WC_Product) {
            $type = $product->get_type();
            if ($type === 'devawbrentbk_booking_simple' || $type === 'devawbrentbk_booking_variable') {
                return true;
            }

            if ($this->storedBookingProductType($productId) !== '') {
                return true;
            }
        }

        if ($variationId > 0) {
            $variation = wc_get_product($variationId);
            if ($variation instanceof \WC_Product && $variation->is_type('variation')) {
                $parent_id = $variation->get_parent_id();
                $parent = wc_get_product($parent_id);
                if ($parent instanceof \WC_Product && $parent->get_type() === 'devawbrentbk_booking_variable') {
                    return true;
                }

                return $this->storedBookingProductType($parent_id) === 'devawbrentbk_booking_variable';
            }
        }

        return false;
    }

    private function storedBookingProductType(int $productId): string
    {
        $stored = (string) get_post_meta($productId, '_devawbrentbk_booking_product_type', true);
        if ($stored === 'devawbrentbk_booking_simple' || $stored === 'devawbrentbk_booking_variable') {
            return $stored;
        }

        $terms = wp_get_object_terms($productId, 'product_type', ['fields' => 'slugs']);
        if (is_array($terms)) {
            if (in_array('devawbrentbk_booking_simple', $terms, true)) {
                return 'devawbrentbk_booking_simple';
            }

            if (in_array('devawbrentbk_booking_variable', $terms, true)) {
                return 'devawbrentbk_booking_variable';
            }

            if (array_intersect(['simple', 'variable', 'grouped', 'external'], $terms) !== []) {
                return '';
            }
        }

        return '';
    }

    private function isValidDate(string $date): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, wp_timezone());

        return $parsed instanceof \DateTimeImmutable && $parsed->format('Y-m-d') === $date;
    }

    private function normalizeRangeError(string $message, string $billingMode): string
    {
        if ($billingMode === 'night') {
            return __('Night bookings require a check-in date before the check-out date.', 'devagent-wbr-rentals-bookings');
        }

        return __('The end date must be the same as or later than the start date.', 'devagent-wbr-rentals-bookings');
    }

    /**
     * @param mixed $reasons
     */
    private function reasonMessage(mixed $reasons): string
    {
        $reasons = is_array($reasons) ? array_values(array_unique(array_map('sanitize_text_field', $reasons))) : [];

        if (in_array('past', $reasons, true)) {
            return __('Past dates cannot be booked.', 'devagent-wbr-rentals-bookings');
        }

        if (in_array('min_units', $reasons, true)) {
            return __('The selected range is shorter than the minimum booking length.', 'devagent-wbr-rentals-bookings');
        }

        if (in_array('blackout', $reasons, true)) {
            return __('One or more selected dates are blocked.', 'devagent-wbr-rentals-bookings');
        }

        if (in_array('capacity', $reasons, true)) {
            return __('The selected dates are no longer available in the requested quantity.', 'devagent-wbr-rentals-bookings');
        }

        if (in_array('blocked_filter', $reasons, true)) {
            return __('The selected dates are blocked by an availability rule.', 'devagent-wbr-rentals-bookings');
        }

        return __('The selected booking dates are not available.', 'devagent-wbr-rentals-bookings');
    }

    /**
     * @return array{valid:bool,errors:string[]}
     */
    private function invalid(string $message): array
    {
        return [
            'valid' => false,
            'errors' => [$message],
        ];
    }
}
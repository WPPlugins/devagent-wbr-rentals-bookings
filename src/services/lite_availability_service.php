<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Services;

use DateTimeImmutable;
use Devawbrentbk\RentalsBookings\Contracts\AvailabilityServiceInterface;
use Devawbrentbk\RentalsBookings\Contracts\BookingRepositoryInterface;
use Devawbrentbk\RentalsBookings\Domain\BlackoutIndex;
use Devawbrentbk\RentalsBookings\Domain\BookingDateRange;
use Devawbrentbk\RentalsBookings\Domain\EffectiveAvailabilitySettingsResolver;
use Devawbrentbk\RentalsBookings\Infrastructure\Cache\AvailabilityCacheStore;

if (! defined('ABSPATH')) {
    exit;
}

final class LiteAvailabilityService implements AvailabilityServiceInterface
{
    public function __construct(
        private EffectiveAvailabilitySettingsResolver $settingsResolver,
        private BookingRepositoryInterface $bookingRepository,
        private AvailabilityCacheStore $cacheStore
    ) {
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function getAvailability(array $query = []): array
    {
        $productId = isset($query['product_id']) ? absint($query['product_id']) : 0;
        $variationId = isset($query['variation_id']) ? absint($query['variation_id']) : 0;
        $rangeStart = isset($query['range_start']) ? sanitize_text_field((string) $query['range_start']) : '';
        $rangeEnd = isset($query['range_end']) ? sanitize_text_field((string) $query['range_end']) : '';
        $quantity = max(1, isset($query['quantity']) ? absint($query['quantity']) : 1);

        if ($productId <= 0 || $rangeStart === '' || $rangeEnd === '') {
            throw new \InvalidArgumentException('Availability query requires product and range parameters.');
        }

        $settings = $this->settingsResolver->resolve($productId, $variationId);
        $billingMode = (string) $settings['billing_mode'];
        $cacheKey = $this->cacheStore->buildKey($productId, $variationId, $billingMode, $rangeStart, $rangeEnd, $settings);
        $cached = $this->cacheStore->get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        $range = BookingDateRange::fromStrings($rangeStart, $rangeEnd, $billingMode);
        $bookings = $this->bookingRepository->findBookings([
            'product_id' => $productId,
            'variation_id' => $variationId,
        ]);

        $payload = $this->buildAvailabilityPayload($productId, $variationId, $quantity, $range, $settings, $bookings);
        $payload = apply_filters('devawbrentbk_availability_result', $payload, $query, $settings, $bookings);

        $this->cacheStore->set($cacheKey, $payload);

        return $payload;
    }

    public function invalidateForProduct(int $productId, int $variationId = 0): void
    {
        $this->cacheStore->invalidateForProduct($productId, $variationId);
    }

    public function invalidateAll(): void
    {
        $this->cacheStore->invalidateAll();
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<int, array<string, mixed>> $bookings
     * @return array<string, mixed>
     */
    private function buildAvailabilityPayload(
        int $productId,
        int $variationId,
        int $quantity,
        BookingDateRange $selectionRange,
        array $settings,
        array $bookings
    ): array {
        $queryContext = [
            'product_id' => $productId,
            'variation_id' => $variationId,
            'range_start' => $selectionRange->startDate(),
            'range_end' => $selectionRange->endDate(),
            'quantity' => $quantity,
            'billing_mode' => $settings['billing_mode'],
        ];
        $queryContext = apply_filters('devawbrentbk_availability_query', $queryContext, $settings);

        $days = [];
        $allDates = BookingDateRange::datesBetween(
            new DateTimeImmutable($selectionRange->startDate(), wp_timezone()),
            new DateTimeImmutable($selectionRange->endDate(), wp_timezone())
        );

        $selectedDates = $selectionRange->selectionDates();
        $occupiedSelectionDates = $selectionRange->occupiedDates();

        $blackouts = $settings['blackouts'] instanceof BlackoutIndex
            ? $settings['blackouts']
            : BlackoutIndex::fromRaw([]);

        $blockedDatesFromFilter = apply_filters('devawbrentbk_blocked_dates', [], $queryContext, $settings, $bookings);
        $blockedDatesFromFilter = is_array($blockedDatesFromFilter)
            ? array_values(array_unique(array_map('sanitize_text_field', $blockedDatesFromFilter)))
            : [];

        $today = wp_date('Y-m-d', null, wp_timezone());

        foreach ($allDates as $date) {
            $capacity = (int) $settings['effective_capacity_per_day'];
            $reasonCodes = [];
            $bookedQuantity = 0;

            if ($date < $today) {
                $reasonCodes[] = 'past';
            }

            $capacityOverride = $blackouts->capacityOverride($date);
            if ($capacityOverride !== null) {
                $capacity = $capacityOverride;
                $reasonCodes[] = 'capacity_override';
            }

            if ($blackouts->isBlocked($date)) {
                $reasonCodes[] = 'blackout';
            }

            if (in_array($date, $blockedDatesFromFilter, true)) {
                $reasonCodes[] = 'blocked_filter';
            }

            foreach ($bookings as $booking) {
                $occupiedDates = isset($booking['occupied_dates']) && is_array($booking['occupied_dates']) ? $booking['occupied_dates'] : [];
                $bookingQuantity = max(1, (int) ($booking['quantity'] ?? 1));

                if (in_array($date, $occupiedDates, true)) {
                    $bookedQuantity += $bookingQuantity;
                }

            }

            $availableQty = max(0, $capacity - $bookedQuantity);
            $isBlocked = in_array('past', $reasonCodes, true)
                || in_array('blackout', $reasonCodes, true)
                || in_array('blocked_filter', $reasonCodes, true)
                || $availableQty < $quantity;

            if ($availableQty < $quantity) {
                $reasonCodes[] = 'capacity';
            }

            $status = 'available';
            if ($isBlocked) {
                $status = 'blocked';
            } elseif ($availableQty < $capacity) {
                $status = 'limited';
            }

            $days[] = [
                'date' => $date,
                'status' => $status,
                'available_qty' => $availableQty,
                'reason_codes' => array_values(array_unique($reasonCodes)),
            ];
        }

        $selectionReasonCodes = [];
        foreach ($days as $day) {
            if (! in_array($day['date'], $selectedDates, true)) {
                continue;
            }

            if ($day['status'] === 'blocked') {
                foreach ($day['reason_codes'] as $code) {
                    $selectionReasonCodes[] = $code;
                }
            }
        }

        if ($selectionRange->units() < (int) $settings['min_units']) {
            $selectionReasonCodes[] = 'min_units';
        }

        foreach ($occupiedSelectionDates as $date) {
            if ($blackouts->isBlocked($date) || in_array($date, $blockedDatesFromFilter, true)) {
                $selectionReasonCodes[] = 'blackout';
                break;
            }
        }


        foreach ($occupiedSelectionDates as $date) {
            $capacity = (int) $settings['effective_capacity_per_day'];
            $capacityOverride = $blackouts->capacityOverride($date);
            if ($capacityOverride !== null) {
                $capacity = $capacityOverride;
            }

            $bookedQuantity = 0;
            foreach ($bookings as $booking) {
                $occupiedDates = isset($booking['occupied_dates']) && is_array($booking['occupied_dates']) ? $booking['occupied_dates'] : [];
                if (in_array($date, $occupiedDates, true)) {
                    $bookedQuantity += max(1, (int) ($booking['quantity'] ?? 1));
                }
            }

            if (max(0, $capacity - $bookedQuantity) < $quantity) {
                $selectionReasonCodes[] = 'capacity';
                break;
            }
        }

        return [
            'product_id' => $productId,
            'variation_id' => $variationId,
            'billing_mode' => (string) $settings['billing_mode'],
            'range_start' => $selectionRange->startDate(),
            'range_end' => $selectionRange->endDate(),
            'days' => $days,
            'selection' => [
                'valid' => $selectionReasonCodes === [],
                'units' => $selectionRange->units(),
                'blocked_reasons' => array_values(array_unique($selectionReasonCodes)),
            ],
            'effective_settings' => [
                'capacity_per_day' => (int) $settings['capacity_per_day'],
                'effective_capacity_per_day' => (int) $settings['effective_capacity_per_day'],
                'min_units' => (int) $settings['min_units'],
            ],
        ];
    }
}

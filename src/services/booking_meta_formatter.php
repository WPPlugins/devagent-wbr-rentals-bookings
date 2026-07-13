<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Services;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingMetaFormatter
{
    /**
     * @param array<string, mixed> $contract
     */
    public function __construct(private array $contract)
    {
    }

    /**
     * @param array<string, mixed> $bookingData
     * @return array<string, mixed>
     */
    public function buildMetaPayload(array $bookingData): array
    {
        $payload = [
            '_devawbrentbk_start_date' => sanitize_text_field((string) ($bookingData['start_date'] ?? '')),
            '_devawbrentbk_end_date' => sanitize_text_field((string) ($bookingData['end_date'] ?? '')),
            '_devawbrentbk_billing_mode' => sanitize_text_field((string) ($bookingData['billing_mode'] ?? 'day')),
            '_devawbrentbk_units' => max(1, absint($bookingData['units'] ?? 1)),
        ];

        $filtered = apply_filters('devawbrentbk_booking_meta_payload', $payload, $bookingData, $this->contract);

        return is_array($filtered) ? $filtered : $payload;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<int, array{name:string,value:string,display:string}>
     */
    public function displayRows(array $payload): array
    {
        $units = max(1, absint($payload['_devawbrentbk_units'] ?? 1));
        $billingMode = sanitize_text_field((string) ($payload['_devawbrentbk_billing_mode'] ?? 'day'));

        return [
            [
                'name' => __('Start date', 'devagent-wbr-rentals-bookings'),
                'value' => $this->formatDate((string) ($payload['_devawbrentbk_start_date'] ?? '')),
                'display' => $this->formatDate((string) ($payload['_devawbrentbk_start_date'] ?? '')),
            ],
            [
                'name' => __('End date', 'devagent-wbr-rentals-bookings'),
                'value' => $this->formatDate((string) ($payload['_devawbrentbk_end_date'] ?? '')),
                'display' => $this->formatDate((string) ($payload['_devawbrentbk_end_date'] ?? '')),
            ],
            [
                'name' => __('Units', 'devagent-wbr-rentals-bookings'),
                'value' => sprintf(
                    /* translators: 1: unit count, 2: unit label */
                    /* translators: 1: number of booking units, 2: singular/plural unit label. */
                    __('%1$d %2$s', 'devagent-wbr-rentals-bookings'),
                    $units,
                    $billingMode === 'night'
                        ? _n('night', 'nights', $units, 'devagent-wbr-rentals-bookings')
                        : _n('day', 'days', $units, 'devagent-wbr-rentals-bookings')
                ),
                'display' => sprintf(
                    /* translators: 1: unit count, 2: unit label */
                    /* translators: 1: number of booking units, 2: singular/plural unit label. */
                    __('%1$d %2$s', 'devagent-wbr-rentals-bookings'),
                    $units,
                    $billingMode === 'night'
                        ? _n('night', 'nights', $units, 'devagent-wbr-rentals-bookings')
                        : _n('day', 'days', $units, 'devagent-wbr-rentals-bookings')
                ),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function bookingSummary(array $payload): string
    {
        $rows = $this->displayRows($payload);
        $parts = [];

        foreach ($rows as $row) {
            $parts[] = sprintf('%s: %s', $row['name'], $row['display']);
        }

        return implode(', ', $parts);
    }

    private function formatDate(string $date): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $date;
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, wp_timezone());
        if (! $parsed instanceof \DateTimeImmutable) {
            return $date;
        }

        return wp_date(get_option('date_format'), $parsed->getTimestamp(), wp_timezone());
    }

}

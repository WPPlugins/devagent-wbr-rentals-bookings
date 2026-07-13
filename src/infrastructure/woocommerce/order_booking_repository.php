<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Infrastructure\Woocommerce;

use Devawbrentbk\RentalsBookings\Contracts\BookingRepositoryInterface;
use Devawbrentbk\RentalsBookings\Domain\BookingDateRange;

if (! defined('ABSPATH')) {
    exit;
}

final class OrderBookingRepository implements BookingRepositoryInterface
{
    /**
     * @param array<string, mixed> $query
     * @return array<int, array<string, mixed>>
     */
    public function findBookings(array $query = []): array
    {
        $productId = isset($query['product_id']) ? absint($query['product_id']) : 0;
        $variationId = isset($query['variation_id']) ? absint($query['variation_id']) : 0;
        $statuses = $this->blockedOrderStatuses();

        if ($productId <= 0) {
            return [];
        }

        $orders = wc_get_orders([
            'limit' => -1,
            'status' => $this->statusesForWooCommerceQuery($statuses),
            'return' => 'objects',
        ]);

        $bookings = [];

        foreach ($orders as $order) {
            if (! $order instanceof \WC_Order) {
                continue;
            }

            foreach ($order->get_items('line_item') as $item) {
                if (! $item instanceof \WC_Order_Item_Product) {
                    continue;
                }

                $itemProductId = (int) $item->get_product_id();
                $itemVariationId = (int) $item->get_variation_id();

                if ($variationId > 0) {
                    if ($itemVariationId !== $variationId) {
                        continue;
                    }
                } elseif ($itemProductId !== $productId) {
                    continue;
                }

                $startDate = (string) $item->get_meta('_devawbrentbk_start_date', true);
                $endDate = (string) $item->get_meta('_devawbrentbk_end_date', true);
                $billingMode = (string) $item->get_meta('_devawbrentbk_billing_mode', true);

                if ($startDate === '' || $endDate === '') {
                    continue;
                }

                try {
                    $range = BookingDateRange::fromStrings($startDate, $endDate, $billingMode);
                } catch (\InvalidArgumentException) {
                    continue;
                }

                $bufferBefore = 0;
                $bufferAfter = 0;
                $quantity = max(1, (int) $item->get_quantity());

                $bookings[] = [
                    'order_id' => $order->get_id(),
                    'order_status' => $this->normalizeOrderStatus((string) $order->get_status()),
                    'product_id' => $itemProductId,
                    'variation_id' => $itemVariationId,
                    'start_date' => $range->startDate(),
                    'end_date' => $range->endDate(),
                    'billing_mode' => $range->billingMode(),
                    'units' => max(1, (int) $item->get_meta('_devawbrentbk_units', true) ?: $range->units()),
                    'buffer_before' => $bufferBefore,
                    'buffer_after' => $bufferAfter,
                    'quantity' => $quantity,
                    'occupied_dates' => $range->occupiedDates(),
                    'buffered_dates' => $range->bufferedDates($bufferBefore, $bufferAfter),
                    'affected_dates' => $range->affectedDates($bufferBefore, $bufferAfter),
                ];
            }
        }

        return $bookings;
    }

    /**
     * @return string[]
     */
    private function blockedOrderStatuses(): array
    {
        $settings = (array) get_option('devawbrentbk_settings', []);
        $selected = isset($settings['blocked_order_statuses']) && is_array($settings['blocked_order_statuses'])
            ? array_values(array_filter(array_map('sanitize_text_field', $settings['blocked_order_statuses'])))
            : [];

        $default = ['wc-processing', 'wc-on-hold', 'wc-completed'];
        $statuses = $selected !== [] ? $selected : $default;
        $statuses = apply_filters('devawbrentbk_blocked_order_statuses', $statuses);

        if (! is_array($statuses) || $statuses === []) {
            return $default;
        }

        $normalized = array_map([$this, 'normalizeOrderStatus'], $statuses);

        return array_values(array_unique(array_filter($normalized)));
    }

    /**
     * @param string[] $statuses
     * @return string[]
     */
    private function statusesForWooCommerceQuery(array $statuses): array
    {
        return array_values(array_unique(array_map(
            static function (string $status): string {
                return str_starts_with($status, 'wc-') ? substr($status, 3) : $status;
            },
            $statuses
        )));
    }

    private function normalizeOrderStatus(string $status): string
    {
        $status = sanitize_text_field($status);

        if ($status === '') {
            return '';
        }

        return str_starts_with($status, 'wc-') ? $status : 'wc-' . $status;
    }
}
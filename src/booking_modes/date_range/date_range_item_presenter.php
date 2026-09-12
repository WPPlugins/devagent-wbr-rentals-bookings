<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes\DateRange;

use Devawbrentbk\RentalsBookings\Contracts\BookingItemPresenterInterface;
use Devawbrentbk\RentalsBookings\Services\BookingMetaFormatter;

if (! defined('ABSPATH')) {
    exit;
}

final class DateRangeItemPresenter implements BookingItemPresenterInterface
{
    /** @param string[] $meta_keys */
    public function __construct(
        private readonly BookingMetaFormatter $formatter,
        private readonly array $meta_keys
    ) {
    }

    public function cartRows(array $payload): array
    {
        return $this->formatter->displayRows($payload);
    }

    public function orderRows(\WC_Order_Item_Product $item): array
    {
        $payload = [];
        foreach ($this->meta_keys as $meta_key) {
            $value = $item->get_meta($meta_key, true);
            if ($value !== '' && $value !== null) {
                $payload[$meta_key] = $value;
            }
        }

        return $payload !== [] ? $this->formatter->displayRows($payload) : [];
    }

    public function summary(array $payload): string
    {
        return $this->formatter->bookingSummary($payload);
    }
}

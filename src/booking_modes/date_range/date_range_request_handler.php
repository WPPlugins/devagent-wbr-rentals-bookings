<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes\DateRange;

use Devawbrentbk\RentalsBookings\BookingModes\BookingValidationResult;
use Devawbrentbk\RentalsBookings\Contracts\BookingRequestHandlerInterface;
use Devawbrentbk\RentalsBookings\Services\BookingMetaFormatter;
use Devawbrentbk\RentalsBookings\Services\BookingRequestValidator;

if (! defined('ABSPATH')) {
    exit;
}

final class DateRangeRequestHandler implements BookingRequestHandlerInterface
{
    public const MODE = 'date_range';

    public function __construct(
        private readonly BookingRequestValidator $validator,
        private readonly BookingMetaFormatter $formatter
    ) {
    }

    public function containsRequestData(): bool
    {
        return $this->postedValue('devawbrentbk_start_date') !== '' || $this->postedValue('devawbrentbk_end_date') !== '';
    }

    public function validateRequest(int $product_id, int $variation_id, int $quantity): BookingValidationResult
    {
        if ($this->containsRequestData() && ! $this->hasValidNonce()) {
            return BookingValidationResult::invalid(
                self::MODE,
                [__('The booking request could not be verified. Please refresh the page and try again.', 'devagent-wbr-rentals-bookings')]
            );
        }

        return $this->wrapValidation(
            $this->validator->validate([
                'product_id' => $product_id,
                'variation_id' => $variation_id,
                'quantity' => $quantity,
                'start_date' => $this->postedValue('devawbrentbk_start_date'),
                'end_date' => $this->postedValue('devawbrentbk_end_date'),
            ])
        );
    }

    public function revalidateCartItem(int $product_id, int $variation_id, int $quantity, array $cart_item): BookingValidationResult
    {
        $payload = isset($cart_item['devawbrentbk_booking']) && is_array($cart_item['devawbrentbk_booking'])
            ? $cart_item['devawbrentbk_booking']
            : [];

        return $this->wrapValidation(
            $this->validator->validate([
                'product_id' => $product_id,
                'variation_id' => $variation_id,
                'quantity' => $quantity,
                'start_date' => (string) ($payload['_devawbrentbk_start_date'] ?? ''),
                'end_date' => (string) ($payload['_devawbrentbk_end_date'] ?? ''),
            ])
        );
    }

    public function buildPayload(BookingValidationResult $result): array
    {
        if (! $result->isValid()) {
            return [];
        }

        return $this->formatter->buildMetaPayload($result->normalizedData());
    }

    /**
     * @param array{valid:bool,errors:string[],data?:array<string,mixed>} $validation
     */
    private function wrapValidation(array $validation): BookingValidationResult
    {
        if (empty($validation['valid'])) {
            return BookingValidationResult::invalid(self::MODE, $validation['errors'] ?? []);
        }

        $data = isset($validation['data']) && is_array($validation['data']) ? $validation['data'] : [];

        return BookingValidationResult::valid(self::MODE, $data);
    }

    private function postedValue(string $key): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The date-range nonce is verified by validateRequest() when booking fields are present.
        return isset($_POST[$key]) ? sanitize_text_field((string) wp_unslash($_POST[$key])) : '';
    }

    private function hasValidNonce(): bool
    {
        if (! isset($_POST['devawbrentbk_booking_nonce'])) {
            return false;
        }

        $nonce = sanitize_text_field((string) wp_unslash($_POST['devawbrentbk_booking_nonce']));

        return false !== wp_verify_nonce($nonce, 'devawbrentbk_booking_request');
    }
}

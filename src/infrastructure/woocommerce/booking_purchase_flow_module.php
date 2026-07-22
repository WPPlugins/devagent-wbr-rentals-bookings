<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Infrastructure\Woocommerce;

use Devawbrentbk\RentalsBookings\Contracts\PricingServiceInterface;
use Devawbrentbk\RentalsBookings\Services\BookingMetaFormatter;
use Devawbrentbk\RentalsBookings\Services\BookingRequestValidator;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingPurchaseFlowModule
{
    private bool $initialized = false;

    /**
     * @param array<string, mixed> $bookingMetaContract
     */
    public function __construct(
        private BookingRequestValidator $bookingRequestValidator,
        private PricingServiceInterface $pricingService,
        private BookingMetaFormatter $bookingMetaFormatter,
        private array $bookingMetaContract
    ) {
    }

    public function init(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->initialized = true;

        add_filter('woocommerce_add_to_cart_validation', [$this, 'validateAddToCart'], 10, 5);
        add_filter('woocommerce_add_cart_item_data', [$this, 'attachCartItemData'], 10, 4);
        add_filter('woocommerce_get_cart_item_from_session', [$this, 'restoreCartItemFromSession'], 10, 3);
        add_action('woocommerce_before_calculate_totals', [$this, 'applyBookingPrices'], 20);
        add_filter('woocommerce_get_item_data', [$this, 'renderCartItemData'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'persistOrderItemMeta'], 10, 4);
        add_action('woocommerce_checkout_process', [$this, 'revalidateCheckout']);
        add_filter('woocommerce_order_item_get_formatted_meta_data', [$this, 'filterFormattedOrderItemMeta'], 10, 2);
    }

    public function validateAddToCart(bool $passed, int $productId, int $quantity, int $variationId = 0, array $variations = []): bool
    {
        unset($variations);

        if (! $passed) {
            return false;
        }

        if (! $this->requestContainsBookingData() && ! $this->isBookingEnabled($productId, $variationId)) {
            return $passed;
        }

        if (! $this->hasValidBookingNonce()) {
            wc_add_notice(__('The booking request could not be verified. Please refresh the page and try again.', 'devagent-wbr-rentals-bookings'), 'error');
            return false;
        }

        $validation = $this->bookingRequestValidator->validate([
            'product_id' => $productId,
            'variation_id' => $variationId,
            'quantity' => $quantity,
            'start_date' => $this->postedValue('devawbrentbk_start_date'),
            'end_date' => $this->postedValue('devawbrentbk_end_date'),
        ]);

        if (! $validation['valid']) {
            foreach ($validation['errors'] as $error) {
                wc_add_notice($error, 'error');
            }

            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $cartItemData
     * @return array<string, mixed>
     */
    public function attachCartItemData(array $cartItemData, int $productId, int $variationId, int $quantity): array
    {
        if (! $this->requestContainsBookingData()) {
            return $cartItemData;
        }

        if (! $this->hasValidBookingNonce()) {
            return $cartItemData;
        }

        $validation = $this->bookingRequestValidator->validate([
            'product_id' => $productId,
            'variation_id' => $variationId,
            'quantity' => $quantity,
            'start_date' => $this->postedValue('devawbrentbk_start_date'),
            'end_date' => $this->postedValue('devawbrentbk_end_date'),
        ]);

        if (! $validation['valid'] || ! isset($validation['data']) || ! is_array($validation['data'])) {
            return $cartItemData;
        }

        $payload = $this->bookingMetaFormatter->buildMetaPayload($validation['data']);

        $cartItemData['devawbrentbk_booking'] = $payload;
        $cartItemData['devawbrentbk_booking_summary'] = $this->bookingMetaFormatter->bookingSummary($payload);
        $cartItemData['devawbrentbk_booking_hash'] = md5(wp_json_encode($payload) ?: '');
        $cartItemData['devawbrentbk_booking_base_price'] = $this->resolveBasePrice($productId, $variationId);

        $filteredCartItemData = apply_filters(
            'devawbrentbk_booking_cart_item_data',
            $cartItemData,
            $payload,
            $productId,
            $variationId,
            $quantity
        );

        return is_array($filteredCartItemData) ? $filteredCartItemData : $cartItemData;
    }

    /**
     * @param array<string, mixed> $cartItem
     * @param array<string, mixed> $sessionValues
     * @return array<string, mixed>
     */
    public function restoreCartItemFromSession(array $cartItem, array $sessionValues, string $cartItemKey): array
    {
        if (isset($sessionValues['devawbrentbk_booking']) && is_array($sessionValues['devawbrentbk_booking'])) {
            $cartItem['devawbrentbk_booking'] = $sessionValues['devawbrentbk_booking'];
        }

        if (isset($sessionValues['devawbrentbk_booking_summary']) && is_string($sessionValues['devawbrentbk_booking_summary'])) {
            $cartItem['devawbrentbk_booking_summary'] = $sessionValues['devawbrentbk_booking_summary'];
        }

        if (isset($sessionValues['devawbrentbk_booking_hash']) && is_string($sessionValues['devawbrentbk_booking_hash'])) {
            $cartItem['devawbrentbk_booking_hash'] = $sessionValues['devawbrentbk_booking_hash'];
        }

        if (isset($sessionValues['devawbrentbk_booking_base_price']) && is_numeric($sessionValues['devawbrentbk_booking_base_price'])) {
            $cartItem['devawbrentbk_booking_base_price'] = (float) $sessionValues['devawbrentbk_booking_base_price'];
        }

        $filteredCartItem = apply_filters(
            'devawbrentbk_booking_cart_item_from_session',
            $cartItem,
            $sessionValues,
            $cartItemKey
        );

        return is_array($filteredCartItem) ? $filteredCartItem : $cartItem;
    }

    public function applyBookingPrices(\WC_Cart $cart): void
    {
        if (is_admin() && ! defined('DOING_AJAX')) {
            return;
        }

        if (did_action('woocommerce_before_calculate_totals') > 1) {
            return;
        }

        foreach ($cart->get_cart() as $cartItemKey => $cartItem) {
            if (! isset($cartItem['data']) || ! $cartItem['data'] instanceof \WC_Product) {
                continue;
            }

            if (! isset($cartItem['devawbrentbk_booking']) || ! is_array($cartItem['devawbrentbk_booking'])) {
                continue;
            }

            $payload = $cartItem['devawbrentbk_booking'];
            $units = max(1, absint($payload['_devawbrentbk_units'] ?? 1));
            $product = $cartItem['data'];
            $basePrice = isset($cartItem['devawbrentbk_booking_base_price']) && is_numeric($cartItem['devawbrentbk_booking_base_price'])
                ? (float) $cartItem['devawbrentbk_booking_base_price']
                : (float) $product->get_price('edit');

            $calculated = $this->pricingService->calculate($basePrice, $units, [
                'cart_item_key' => $cartItemKey,
                'product_id' => isset($cartItem['product_id']) ? absint($cartItem['product_id']) : $product->get_id(),
                'variation_id' => isset($cartItem['variation_id']) ? absint($cartItem['variation_id']) : 0,
                'booking_payload' => $payload,
                'cart_item' => $cartItem,
                'quantity' => isset($cartItem['quantity']) ? max(1, absint($cartItem['quantity'])) : 1,
            ]);

            $product->set_price(wc_format_decimal($calculated));
        }
    }

    /**
     * @param array<int, array{name:string,value:string}> $itemData
     * @param array<string, mixed> $cartItem
     * @return array<int, array{name:string,value:string}>
     */
    public function renderCartItemData(array $itemData, array $cartItem): array
    {
        if (! isset($cartItem['devawbrentbk_booking']) || ! is_array($cartItem['devawbrentbk_booking'])) {
            return $itemData;
        }

        foreach ($this->bookingMetaFormatter->displayRows($cartItem['devawbrentbk_booking']) as $row) {
            $itemData[] = [
                'name' => $row['name'],
                'value' => $row['display'],
            ];
        }

        return $itemData;
    }

    /**
     * @param array<string, mixed> $values
     */
    public function persistOrderItemMeta(\WC_Order_Item_Product $item, string $cartItemKey, array $values, \WC_Order $order): void
    {
        if (! isset($values['devawbrentbk_booking']) || ! is_array($values['devawbrentbk_booking'])) {
            return;
        }

        $payload = $values['devawbrentbk_booking'];
        $metaKeys = isset($this->bookingMetaContract['meta_keys']) && is_array($this->bookingMetaContract['meta_keys'])
            ? array_keys($this->bookingMetaContract['meta_keys'])
            : [];

        foreach ($metaKeys as $metaKey) {
            if (array_key_exists($metaKey, $payload)) {
                $item->add_meta_data($metaKey, $payload[$metaKey], true);
            }
        }

        do_action(
            'devawbrentbk_booking_order_item_created',
            $item,
            $cartItemKey,
            $values,
            $order,
            $payload
        );
    }

    public function revalidateCheckout(): void
    {
        if (! WC()->cart instanceof \WC_Cart) {
            return;
        }

        foreach (WC()->cart->get_cart() as $cartItem) {
            if (! isset($cartItem['devawbrentbk_booking']) || ! is_array($cartItem['devawbrentbk_booking'])) {
                continue;
            }

            $productId = isset($cartItem['product_id']) ? absint($cartItem['product_id']) : 0;
            $variationId = isset($cartItem['variation_id']) ? absint($cartItem['variation_id']) : 0;
            $quantity = isset($cartItem['quantity']) ? absint($cartItem['quantity']) : 1;
            $payload = $cartItem['devawbrentbk_booking'];

            $validation = $this->bookingRequestValidator->validate([
                'product_id' => $productId,
                'variation_id' => $variationId,
                'quantity' => $quantity,
                'start_date' => (string) ($payload['_devawbrentbk_start_date'] ?? ''),
                'end_date' => (string) ($payload['_devawbrentbk_end_date'] ?? ''),
            ]);

            if (! $validation['valid']) {
                $message = $validation['errors'][0] ?? __('A booking in your cart is no longer available.', 'devagent-wbr-rentals-bookings');
                wc_add_notice(
                    sprintf(
                        /* translators: %s: booking validation error */
                        __('Your booking could not be confirmed at checkout: %s', 'devagent-wbr-rentals-bookings'),
                        $message
                    ),
                    'error'
                );
            }
        }
    }

    /**
     * @param array<int, \stdClass> $formattedMeta
     * @return array<int, \stdClass>
     */
    public function filterFormattedOrderItemMeta(array $formattedMeta, \WC_Order_Item $item): array
    {
        if (! $item instanceof \WC_Order_Item_Product) {
            return $formattedMeta;
        }

        $payload = $this->extractPayloadFromOrderItem($item);
        if ($payload === []) {
            return $formattedMeta;
        }

        $allowed = array_keys($this->bookingMetaContract['meta_keys'] ?? []);

        foreach ($formattedMeta as $metaId => $metaObject) {
            if (isset($metaObject->key) && in_array((string) $metaObject->key, $allowed, true)) {
                unset($formattedMeta[$metaId]);
            }
        }

        foreach ($this->bookingMetaFormatter->displayRows($payload) as $index => $row) {
            $meta = new \stdClass();
            $meta->key = 'devawbrentbk_display_' . $index;
            $meta->value = $row['value'];
            $meta->display_key = $row['name'];
            $meta->display_value = wp_kses_post($row['display']);
            $formattedMeta[] = $meta;
        }

        return $formattedMeta;
    }

    private function requestContainsBookingData(): bool
    {
        return $this->postedValue('devawbrentbk_start_date') !== '' || $this->postedValue('devawbrentbk_end_date') !== '';
    }

    private function postedValue(string $key): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Booking fields are read during WooCommerce add-to-cart validation; nonce is verified separately when booking data is present.
        return isset($_POST[$key]) ? sanitize_text_field((string) wp_unslash($_POST[$key])) : '';
    }

    private function hasValidBookingNonce(): bool
    {
        if (! $this->requestContainsBookingData()) {
            return true;
        }

        if (! isset($_POST['devawbrentbk_booking_nonce'])) {
            return false;
        }

        $nonce = sanitize_text_field((string) wp_unslash($_POST['devawbrentbk_booking_nonce']));

        return false !== wp_verify_nonce($nonce, 'devawbrentbk_booking_request');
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

    /**
     * @return array<string, mixed>
     */
    private function extractPayloadFromOrderItem(\WC_Order_Item_Product $item): array
    {
        $payload = [];
        $metaKeys = array_keys($this->bookingMetaContract['meta_keys'] ?? []);

        foreach ($metaKeys as $metaKey) {
            $value = $item->get_meta($metaKey, true);
            if ($value !== '' && $value !== null) {
                $payload[$metaKey] = $value;
            }
        }

        return $payload;
    }

    private function resolveBasePrice(int $productId, int $variationId): float
    {
        $product = wc_get_product($variationId > 0 ? $variationId : $productId);

        if (! $product instanceof \WC_Product) {
            return 0.0;
        }

        return (float) $product->get_price('edit');
    }
}

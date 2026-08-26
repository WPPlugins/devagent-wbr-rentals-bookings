<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Infrastructure\Woocommerce;

use Devawbrentbk\RentalsBookings\BookingModes\BookingModeCartContract;
use Devawbrentbk\RentalsBookings\BookingModes\BookingModeRegistry;
use Devawbrentbk\RentalsBookings\BookingModes\DateRange\DateRangeRequestHandler;
use Devawbrentbk\RentalsBookings\Contracts\BookingModeResolverInterface;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingPurchaseFlowModule
{
    private bool $initialized = false;

    public function __construct(
        private readonly BookingModeResolverInterface $booking_mode_resolver,
        private readonly BookingModeRegistry $booking_mode_registry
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
        add_filter('woocommerce_hidden_order_itemmeta', [$this, 'hideBookingModeOrderMeta'], 10, 1);
    }

    public function validateAddToCart(bool $passed, int $productId, int $quantity, int $variationId = 0, array $variations = []): bool
    {
        unset($variations);

        if (! $passed) {
            return false;
        }

        if (! $this->requestContainsAnyBookingData() && ! $this->isBookingEnabled($productId, $variationId)) {
            return $passed;
        }

        $resolution = $this->booking_mode_resolver->resolve($productId, $variationId);
        if (! $resolution->isAvailable()) {
            $this->addUnavailableModeNotice();
            return false;
        }

        $definition = $this->booking_mode_registry->get($resolution->bookingMode());
        if ($definition === null) {
            $this->addUnavailableModeNotice();
            return false;
        }

        $validation = $definition->requestHandler()->validateRequest($productId, $variationId, $quantity);
        if (! $validation->isValid()) {
            foreach ($validation->errors() as $error) {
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
        $resolution = $this->booking_mode_resolver->resolve($productId, $variationId);
        if (! $resolution->isAvailable()) {
            return $cartItemData;
        }

        $definition = $this->booking_mode_registry->get($resolution->bookingMode());
        if ($definition === null || ! $definition->requestHandler()->containsRequestData()) {
            return $cartItemData;
        }

        $validation = $definition->requestHandler()->validateRequest($productId, $variationId, $quantity);
        if (! $validation->isValid()) {
            return $cartItemData;
        }

        $payload = $definition->requestHandler()->buildPayload($validation);
        $booking_mode = $resolution->bookingMode();

        $cartItemData[BookingModeCartContract::MODE_KEY] = $booking_mode;
        if ($booking_mode === DateRangeRequestHandler::MODE) {
            $cartItemData[BookingModeCartContract::DATE_RANGE_PAYLOAD_KEY] = $payload;
        } else {
            $cartItemData[BookingModeCartContract::CUSTOM_PAYLOAD_KEY] = $payload;
        }

        $cartItemData[BookingModeCartContract::SUMMARY_KEY] = $definition->itemPresenter()->summary($payload);
        $cartItemData[BookingModeCartContract::HASH_KEY] = $booking_mode === DateRangeRequestHandler::MODE
            ? md5(wp_json_encode($payload) ?: '')
            : md5(wp_json_encode(['booking_mode' => $booking_mode, 'payload' => $payload]) ?: '');
        $cartItemData[BookingModeCartContract::BASE_PRICE_KEY] = $this->resolveBasePrice($productId, $variationId);

        if ($booking_mode === DateRangeRequestHandler::MODE) {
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

        return $cartItemData;
    }

    /**
     * @param array<string, mixed> $cartItem
     * @param array<string, mixed> $sessionValues
     * @return array<string, mixed>
     */
    public function restoreCartItemFromSession(array $cartItem, array $sessionValues, string $cartItemKey): array
    {
        $has_date_range_payload = isset($sessionValues[BookingModeCartContract::DATE_RANGE_PAYLOAD_KEY])
            && is_array($sessionValues[BookingModeCartContract::DATE_RANGE_PAYLOAD_KEY]);
        $booking_mode = isset($sessionValues[BookingModeCartContract::MODE_KEY]) && is_scalar($sessionValues[BookingModeCartContract::MODE_KEY])
            ? sanitize_key((string) $sessionValues[BookingModeCartContract::MODE_KEY])
            : ($has_date_range_payload ? DateRangeRequestHandler::MODE : '');

        if ($booking_mode !== '') {
            $cartItem[BookingModeCartContract::MODE_KEY] = $booking_mode;
        }

        if ($has_date_range_payload) {
            $cartItem[BookingModeCartContract::DATE_RANGE_PAYLOAD_KEY] = $sessionValues[BookingModeCartContract::DATE_RANGE_PAYLOAD_KEY];
        }

        if (isset($sessionValues[BookingModeCartContract::CUSTOM_PAYLOAD_KEY]) && is_array($sessionValues[BookingModeCartContract::CUSTOM_PAYLOAD_KEY])) {
            $cartItem[BookingModeCartContract::CUSTOM_PAYLOAD_KEY] = $sessionValues[BookingModeCartContract::CUSTOM_PAYLOAD_KEY];
        }

        if (isset($sessionValues[BookingModeCartContract::SUMMARY_KEY]) && is_string($sessionValues[BookingModeCartContract::SUMMARY_KEY])) {
            $cartItem[BookingModeCartContract::SUMMARY_KEY] = $sessionValues[BookingModeCartContract::SUMMARY_KEY];
        }

        if (isset($sessionValues[BookingModeCartContract::HASH_KEY]) && is_string($sessionValues[BookingModeCartContract::HASH_KEY])) {
            $cartItem[BookingModeCartContract::HASH_KEY] = $sessionValues[BookingModeCartContract::HASH_KEY];
        }

        if (isset($sessionValues[BookingModeCartContract::BASE_PRICE_KEY]) && is_numeric($sessionValues[BookingModeCartContract::BASE_PRICE_KEY])) {
            $cartItem[BookingModeCartContract::BASE_PRICE_KEY] = (float) $sessionValues[BookingModeCartContract::BASE_PRICE_KEY];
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

            $booking_mode = $this->bookingModeFromCartItem($cartItem);
            if ($booking_mode === '') {
                continue;
            }

            $definition = $this->booking_mode_registry->get($booking_mode);
            if ($definition === null) {
                continue;
            }

            $payload = $this->payloadFromCartItem($cartItem, $booking_mode);
            if ($payload === null) {
                continue;
            }

            $product = $cartItem['data'];
            $basePrice = isset($cartItem[BookingModeCartContract::BASE_PRICE_KEY]) && is_numeric($cartItem[BookingModeCartContract::BASE_PRICE_KEY])
                ? (float) $cartItem[BookingModeCartContract::BASE_PRICE_KEY]
                : (float) $product->get_price('edit');

            $calculated = $definition->pricingStrategy()->calculate($basePrice, [
                'cart_item_key' => $cartItemKey,
                'product_id' => isset($cartItem['product_id']) ? absint($cartItem['product_id']) : $product->get_id(),
                'variation_id' => isset($cartItem['variation_id']) ? absint($cartItem['variation_id']) : 0,
                'booking_payload' => $payload,
                'booking_mode' => $booking_mode,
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
        $booking_mode = $this->bookingModeFromCartItem($cartItem);
        if ($booking_mode === '') {
            return $itemData;
        }

        $definition = $this->booking_mode_registry->get($booking_mode);
        $payload = $this->payloadFromCartItem($cartItem, $booking_mode);
        if ($definition === null || $payload === null) {
            return $itemData;
        }

        foreach ($definition->itemPresenter()->cartRows($payload) as $row) {
            $itemData[] = [
                'name' => $row['name'],
                'value' => $row['display'],
            ];
        }

        return $itemData;
    }

    /** @param array<string, mixed> $values */
    public function persistOrderItemMeta(\WC_Order_Item_Product $item, string $cartItemKey, array $values, \WC_Order $order): void
    {
        $booking_mode = $this->bookingModeFromCartItem($values);
        if ($booking_mode === '') {
            return;
        }

        $definition = $this->booking_mode_registry->get($booking_mode);
        $payload = $this->payloadFromCartItem($values, $booking_mode);
        if ($definition === null || $payload === null) {
            return;
        }

        $item->add_meta_data(BookingModeCartContract::ORDER_MODE_META_KEY, $booking_mode, true);
        $definition->orderPersistence()->persist($item, $cartItemKey, $values, $order, $payload);
    }

    public function revalidateCheckout(): void
    {
        if (! WC()->cart instanceof \WC_Cart) {
            return;
        }

        foreach (WC()->cart->get_cart() as $cartItem) {
            $booking_mode = $this->bookingModeFromCartItem($cartItem);
            if ($booking_mode === '') {
                continue;
            }

            $definition = $this->booking_mode_registry->get($booking_mode);
            if ($definition === null) {
                $this->addCheckoutUnavailableModeNotice();
                continue;
            }

            $productId = isset($cartItem['product_id']) ? absint($cartItem['product_id']) : 0;
            $variationId = isset($cartItem['variation_id']) ? absint($cartItem['variation_id']) : 0;
            $quantity = isset($cartItem['quantity']) ? max(1, absint($cartItem['quantity'])) : 1;
            $validation = $definition->requestHandler()->revalidateCartItem($productId, $variationId, $quantity, $cartItem);

            if (! $validation->isValid()) {
                $message = $validation->errors()[0] ?? __('A booking in your cart is no longer available.', 'devagent-wbr-rentals-bookings');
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

        $stored_mode = $item->get_meta(BookingModeCartContract::ORDER_MODE_META_KEY, true);
        $booking_mode = is_scalar($stored_mode) && sanitize_key((string) $stored_mode) !== ''
            ? sanitize_key((string) $stored_mode)
            : DateRangeRequestHandler::MODE;
        $definition = $this->booking_mode_registry->get($booking_mode);

        foreach ($formattedMeta as $metaId => $metaObject) {
            if (isset($metaObject->key) && (string) $metaObject->key === BookingModeCartContract::ORDER_MODE_META_KEY) {
                unset($formattedMeta[$metaId]);
            }
        }

        if ($definition === null) {
            return $formattedMeta;
        }

        $hidden_keys = $definition->orderPersistence()->metaKeys();
        foreach ($formattedMeta as $metaId => $metaObject) {
            if (isset($metaObject->key) && in_array((string) $metaObject->key, $hidden_keys, true)) {
                unset($formattedMeta[$metaId]);
            }
        }

        foreach ($definition->itemPresenter()->orderRows($item) as $index => $row) {
            $meta = new \stdClass();
            $meta->key = 'devawbrentbk_display_' . $index;
            $meta->value = $row['value'];
            $meta->display_key = $row['name'];
            $meta->display_value = wp_kses_post($row['display']);
            $formattedMeta[] = $meta;
        }

        return $formattedMeta;
    }

    /** @param string[] $hidden_meta */
    public function hideBookingModeOrderMeta(array $hidden_meta): array
    {
        if (! in_array(BookingModeCartContract::ORDER_MODE_META_KEY, $hidden_meta, true)) {
            $hidden_meta[] = BookingModeCartContract::ORDER_MODE_META_KEY;
        }

        return $hidden_meta;
    }

    private function requestContainsAnyBookingData(): bool
    {
        foreach ($this->booking_mode_registry->all() as $definition) {
            if ($definition->requestHandler()->containsRequestData()) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $cart_item */
    private function bookingModeFromCartItem(array $cart_item): string
    {
        if (isset($cart_item[BookingModeCartContract::MODE_KEY]) && is_scalar($cart_item[BookingModeCartContract::MODE_KEY])) {
            $mode = sanitize_key((string) $cart_item[BookingModeCartContract::MODE_KEY]);
            if ($mode !== '') {
                return $mode;
            }
        }

        return isset($cart_item[BookingModeCartContract::DATE_RANGE_PAYLOAD_KEY])
            && is_array($cart_item[BookingModeCartContract::DATE_RANGE_PAYLOAD_KEY])
            ? DateRangeRequestHandler::MODE
            : '';
    }

    /**
     * @param array<string, mixed> $cart_item
     * @return array<string, mixed>|null
     */
    private function payloadFromCartItem(array $cart_item, string $booking_mode): ?array
    {
        $key = $booking_mode === DateRangeRequestHandler::MODE
            ? BookingModeCartContract::DATE_RANGE_PAYLOAD_KEY
            : BookingModeCartContract::CUSTOM_PAYLOAD_KEY;

        return isset($cart_item[$key]) && is_array($cart_item[$key]) ? $cart_item[$key] : null;
    }

    private function addUnavailableModeNotice(): void
    {
        wc_add_notice(
            __('The booking mode configured for this product is not currently available. Please contact the store or try again later.', 'devagent-wbr-rentals-bookings'),
            'error'
        );
    }

    private function addCheckoutUnavailableModeNotice(): void
    {
        wc_add_notice(
            __('A booking in your cart uses a booking mode that is no longer available. Checkout cannot continue until that booking is removed or the required add-on is restored.', 'devagent-wbr-rentals-bookings'),
            'error'
        );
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

    private function resolveBasePrice(int $productId, int $variationId): float
    {
        $product = wc_get_product($variationId > 0 ? $variationId : $productId);

        if (! $product instanceof \WC_Product) {
            return 0.0;
        }

        return (float) $product->get_price('edit');
    }
}

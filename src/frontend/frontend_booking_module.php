<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Frontend;

use Devawbrentbk\RentalsBookings\Admin\AdminModule;
use Devawbrentbk\RentalsBookings\BookingModes\BookingModeRegistry;
use Devawbrentbk\RentalsBookings\BookingModes\UnavailableBookingFrontendRenderer;
use Devawbrentbk\RentalsBookings\Contracts\BookingModeResolverInterface;

if (! defined('ABSPATH')) {
    exit;
}

final class FrontendBookingModule
{
    private bool $initialized = false;

    public function __construct(
        private readonly AdminModule $admin_module,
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

        add_action('wp_enqueue_scripts', [$this, 'registerAssets']);
        add_action('woocommerce_before_add_to_cart_button', [$this, 'renderProductPicker'], 8);
        add_filter('woocommerce_is_sold_individually', [$this, 'filterBookingSoldIndividually'], 10, 2);
        add_filter('woocommerce_loop_add_to_cart_link', [$this, 'filterLoopAddToCartLink'], 10, 3);
    }

    public function registerAssets(): void
    {
        foreach ($this->booking_mode_registry->all() as $definition) {
            $definition->frontendRenderer()->registerAssets();
        }
    }

    public function renderProductPicker(): void
    {
        global $product;

        if (! $product instanceof \WC_Product || ! $this->isBookingProduct($product)) {
            return;
        }

        $product_id = $product->get_id();
        $requires_variation = $product->get_type() === 'devawbrentbk_booking_variable';
        $resolution = $this->booking_mode_resolver->resolve($product_id, 0);

        if (! $resolution->isAvailable()) {
            (new UnavailableBookingFrontendRenderer($resolution->bookingMode()))->render($product_id, $requires_variation);
            return;
        }

        $definition = $this->booking_mode_registry->get($resolution->bookingMode());
        if ($definition === null) {
            (new UnavailableBookingFrontendRenderer($resolution->bookingMode()))->render($product_id, $requires_variation);
            return;
        }

        $definition->frontendRenderer()->render($product_id, $requires_variation);
    }

    public function filterBookingSoldIndividually(bool $sold_individually, \WC_Product $product): bool
    {
        if (! $this->isBookingProduct($product)) {
            return $sold_individually;
        }

        $settings = $this->admin_module->settings();

        return ($settings['show_quantity_selector'] ?? 'no') === 'yes' ? false : true;
    }

    public function filterLoopAddToCartLink(string $html, \WC_Product $product, array $args = []): string
    {
        unset($args);

        if (! $this->isBookingProduct($product)) {
            return $html;
        }

        $label = __('Make a reservation', 'devagent-wbr-rentals-bookings');

        return sprintf(
            '<a href="%s" aria-label="%s" class="%s">%s</a>',
            esc_url($product->get_permalink()),
            esc_attr($label),
            esc_attr('button product_type_' . $product->get_type() . ' devawbrentbk-booking-loop-button'),
            esc_html($label)
        );
    }

    private function isBookingProduct(\WC_Product $product): bool
    {
        $type = $product->get_type();

        if ($type === 'devawbrentbk_booking_simple' || $type === 'devawbrentbk_booking_variable') {
            return true;
        }

        if ($this->storedBookingProductType($product->get_id()) !== '') {
            return true;
        }

        if ($product->is_type('variation')) {
            $parent_id = $product->get_parent_id();
            $parent = wc_get_product($parent_id);
            if ($parent instanceof \WC_Product && $parent->get_type() === 'devawbrentbk_booking_variable') {
                return true;
            }

            return $this->storedBookingProductType($parent_id) === 'devawbrentbk_booking_variable';
        }

        return false;
    }

    private function storedBookingProductType(int $product_id): string
    {
        $terms = wp_get_object_terms($product_id, 'product_type', ['fields' => 'slugs']);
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

        $stored = (string) get_post_meta($product_id, '_devawbrentbk_booking_product_type', true);
        if ($stored === 'devawbrentbk_booking_simple' || $stored === 'devawbrentbk_booking_variable') {
            return $stored;
        }

        return '';
    }
}

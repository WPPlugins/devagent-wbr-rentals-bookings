<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Frontend;

use Devawbrentbk\RentalsBookings\Admin\AdminModule;
use Devawbrentbk\RentalsBookings\Domain\EffectiveAvailabilitySettingsResolver;

if (! defined('ABSPATH')) {
    exit;
}

final class FrontendBookingModule
{
    private AdminModule $admin_module;

    /**
     * @var array<string, mixed>
     */
    private array $api_contract;

    private EffectiveAvailabilitySettingsResolver $availabilitySettingsResolver;

    private bool $initialized = false;

    /**
     * @param array<string, mixed> $api_contract
     */
    public function __construct(
        AdminModule $admin_module,
        array $api_contract,
        EffectiveAvailabilitySettingsResolver $availabilitySettingsResolver
    ) {
        $this->admin_module = $admin_module;
        $this->api_contract = $api_contract;
        $this->availabilitySettingsResolver = $availabilitySettingsResolver;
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
        $vendorAsset = $this->resolveVendorAsset();
        $frontendCssPath = DEVAWBRENTBK_PLUGIN_DIR . '/assets/css/frontend_booking.css';
        $frontendJsPath = DEVAWBRENTBK_PLUGIN_DIR . '/assets/js/frontend_booking.js';

        wp_register_style(
            'devawbrentbk-air-datepicker',
            $vendorAsset['css_url'],
            [],
            $vendorAsset['version']
        );

        wp_register_script(
            'devawbrentbk-air-datepicker',
            $vendorAsset['js_url'],
            [],
            $vendorAsset['version'],
            true
        );

        wp_register_style(
            'devawbrentbk-frontend-booking',
            DEVAWBRENTBK_PLUGIN_URL . 'assets/css/frontend_booking.css',
            ['devawbrentbk-air-datepicker'],
            file_exists($frontendCssPath) ? (string) filemtime($frontendCssPath) : DEVAWBRENTBK_VERSION
        );

        wp_register_script(
            'devawbrentbk-frontend-booking',
            DEVAWBRENTBK_PLUGIN_URL . 'assets/js/frontend_booking.js',
            ['devawbrentbk-air-datepicker'],
            file_exists($frontendJsPath) ? (string) filemtime($frontendJsPath) : DEVAWBRENTBK_VERSION,
            true
        );
    }

    public function renderProductPicker(): void
    {
        global $product;

        if (! $product instanceof \WC_Product) {
            return;
        }

        $productId = $product->get_id();
        if (! $this->isBookingProduct($product)) {
            return;
        }

        $requiresVariation = $product->get_type() === 'devawbrentbk_booking_variable';

        $this->enqueuePickerAssets($productId, $requiresVariation);
        $this->renderPickerMarkup($productId, $requiresVariation);
    }

    private function enqueuePickerAssets(int $product_id, bool $requires_variation): void
    {
        $settings = $this->admin_module->settings();
        $namespace = (string) ($this->api_contract['namespace'] ?? 'devawbrentbk/v1');
        $route = (string) ($this->api_contract['route'] ?? '/availability');
        $effectiveSettings = $this->availabilitySettingsResolver->resolve($product_id, 0);

        wp_enqueue_style('devawbrentbk-air-datepicker');
        wp_enqueue_style('devawbrentbk-frontend-booking');
        wp_enqueue_script('devawbrentbk-air-datepicker');
        wp_enqueue_script('devawbrentbk-frontend-booking');

        wp_localize_script('devawbrentbk-frontend-booking', 'devawbrentbkBooking', [
            'restUrl' => esc_url_raw(rest_url(trim($namespace, '/') . $route)),
            'productId' => $product_id,
            'billingMode' => (string) ($effectiveSettings['billing_mode'] ?? $settings['billing_mode']),
            'showRemainingAvailability' => (string) $settings['show_remaining_availability'],
            'showQuantitySelector' => (string) ($settings['show_quantity_selector'] ?? 'no'),
            'resourceLabelSingular' => (string) $settings['resource_label_singular'],
            'resourceLabelPlural' => (string) $settings['resource_label_plural'],
            'todayYmd' => wp_date('Y-m-d', null, wp_timezone()),
            'dateFormat' => get_option('date_format'),
            'dateLocale' => str_replace('_', '-', determine_locale()),
            'requiresVariation' => $requires_variation ? 'yes' : 'no',
            'bookingNonce' => wp_create_nonce('devawbrentbk_booking_request'),
            'i18n' => [
                'selectVariation' => __('Select a variation before choosing booking dates.', 'devagent-wbr-rentals-bookings'),
                'loading' => __('Loading availability...', 'devagent-wbr-rentals-bookings'),
                'requestFailed' => __('Availability could not be loaded. Please reload the page and try again.', 'devagent-wbr-rentals-bookings'),
                'selectionRequired' => __('Choose the booking date or date range before adding the product to the cart.', 'devagent-wbr-rentals-bookings'),
                'selectionReady' => __('Selected booking:', 'devagent-wbr-rentals-bookings'),
                'available' => __('Available', 'devagent-wbr-rentals-bookings'),
                'limited' => __('Limited', 'devagent-wbr-rentals-bookings'),
                'unavailable' => __('Unavailable', 'devagent-wbr-rentals-bookings'),
                'remainingLabel' => __('Remaining availability', 'devagent-wbr-rentals-bookings'),
                'remainingAvailabilityHelp' => __('The text below each date shows the remaining availability for this product.', 'devagent-wbr-rentals-bookings'),
                'makeReservation' => __('Make a reservation', 'devagent-wbr-rentals-bookings'),
                'rangeSeparator' => __('to', 'devagent-wbr-rentals-bookings'),
                'singleDay' => __('1 day', 'devagent-wbr-rentals-bookings'),
                'singleNight' => __('1 night', 'devagent-wbr-rentals-bookings'),
                'days' => __('days', 'devagent-wbr-rentals-bookings'),
                'nights' => __('nights', 'devagent-wbr-rentals-bookings'),
                'sameDayNotAllowed' => __('For night bookings, choose a check-in date before the check-out date.', 'devagent-wbr-rentals-bookings'),
                /* translators: %s: available quantity for the selected booking dates. */
                'quantityExceedsAvailability' => __('Selected quantity exceeds the remaining availability for the selected dates. Available: %s.', 'devagent-wbr-rentals-bookings'),
            ],
            'calendarLocale' => [
                'days' => [__('Sunday', 'devagent-wbr-rentals-bookings'), __('Monday', 'devagent-wbr-rentals-bookings'), __('Tuesday', 'devagent-wbr-rentals-bookings'), __('Wednesday', 'devagent-wbr-rentals-bookings'), __('Thursday', 'devagent-wbr-rentals-bookings'), __('Friday', 'devagent-wbr-rentals-bookings'), __('Saturday', 'devagent-wbr-rentals-bookings')],
                'daysShort' => [__('Sun', 'devagent-wbr-rentals-bookings'), __('Mon', 'devagent-wbr-rentals-bookings'), __('Tue', 'devagent-wbr-rentals-bookings'), __('Wed', 'devagent-wbr-rentals-bookings'), __('Thu', 'devagent-wbr-rentals-bookings'), __('Fri', 'devagent-wbr-rentals-bookings'), __('Sat', 'devagent-wbr-rentals-bookings')],
                'daysMin' => [__('SU', 'devagent-wbr-rentals-bookings'), __('MO', 'devagent-wbr-rentals-bookings'), __('TU', 'devagent-wbr-rentals-bookings'), __('WE', 'devagent-wbr-rentals-bookings'), __('TH', 'devagent-wbr-rentals-bookings'), __('FR', 'devagent-wbr-rentals-bookings'), __('SA', 'devagent-wbr-rentals-bookings')],
                'months' => [__('January', 'devagent-wbr-rentals-bookings'), __('February', 'devagent-wbr-rentals-bookings'), __('March', 'devagent-wbr-rentals-bookings'), __('April', 'devagent-wbr-rentals-bookings'), __('May', 'devagent-wbr-rentals-bookings'), __('June', 'devagent-wbr-rentals-bookings'), __('July', 'devagent-wbr-rentals-bookings'), __('August', 'devagent-wbr-rentals-bookings'), __('September', 'devagent-wbr-rentals-bookings'), __('October', 'devagent-wbr-rentals-bookings'), __('November', 'devagent-wbr-rentals-bookings'), __('December', 'devagent-wbr-rentals-bookings')],
                'monthsShort' => [__('Jan', 'devagent-wbr-rentals-bookings'), __('Feb', 'devagent-wbr-rentals-bookings'), __('Mar', 'devagent-wbr-rentals-bookings'), __('Apr', 'devagent-wbr-rentals-bookings'), __('May', 'devagent-wbr-rentals-bookings'), __('Jun', 'devagent-wbr-rentals-bookings'), __('Jul', 'devagent-wbr-rentals-bookings'), __('Aug', 'devagent-wbr-rentals-bookings'), __('Sep', 'devagent-wbr-rentals-bookings'), __('Oct', 'devagent-wbr-rentals-bookings'), __('Nov', 'devagent-wbr-rentals-bookings'), __('Dec', 'devagent-wbr-rentals-bookings')],
                'today' => __('Today', 'devagent-wbr-rentals-bookings'),
                'clear' => __('Clear', 'devagent-wbr-rentals-bookings'),
                'dateFormat' => 'yyyy-MM-dd',
                'timeFormat' => 'HH:mm',
                'firstDay' => 1,
            ],
        ]);
    }

    private function renderPickerMarkup(int $product_id, bool $requires_variation): void
    {
        echo '<div class="devawbrentbk-booking-surface" data-devawbrentbk-product-id="' . esc_attr((string) $product_id) . '" data-devawbrentbk-requires-variation="' . esc_attr($requires_variation ? 'yes' : 'no') . '">';
        echo '<h3>' . esc_html__('Booking dates', 'devagent-wbr-rentals-bookings') . '</h3>';
        echo '<p class="devawbrentbk-booking-help">' . esc_html__('Choose your booking dates directly on the calendar. Unavailable dates are disabled automatically.', 'devagent-wbr-rentals-bookings') . '</p>';

        $settings = $this->admin_module->settings();
        if (($settings['show_remaining_availability'] ?? 'no') === 'yes') {
            echo '<p class="devawbrentbk-booking-availability-help">' . esc_html__('The text below each date shows the remaining availability for this product.', 'devagent-wbr-rentals-bookings') . '</p>';
        }

        echo '<div class="devawbrentbk-booking-calendar" data-devawbrentbk-calendar></div>';
        echo '<div class="devawbrentbk-booking-selection" data-devawbrentbk-selection aria-live="polite"></div>';
        echo '<div class="devawbrentbk-booking-feedback" data-devawbrentbk-feedback aria-live="polite"></div>';
        wp_nonce_field('devawbrentbk_booking_request', 'devawbrentbk_booking_nonce');
        echo '<input type="hidden" name="devawbrentbk_start_date" class="devawbrentbk-hidden-start-date" value="" />';
        echo '<input type="hidden" name="devawbrentbk_end_date" class="devawbrentbk-hidden-end-date" value="" />';
        echo '<input type="hidden" name="devawbrentbk_variation_id" class="devawbrentbk-hidden-variation-id" value="" />';

        do_action('devawbrentbk_frontend_booking_surface_after', $product_id, $requires_variation);

        echo '</div>';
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

    /**
     * @return array{css_url:string,js_url:string,version:string}
     */
    private function resolveVendorAsset(): array
    {
        $cssPath = DEVAWBRENTBK_PLUGIN_DIR . '/vendor/air-datepicker/air-datepicker.css';
        $jsPath = DEVAWBRENTBK_PLUGIN_DIR . '/vendor/air-datepicker/air-datepicker.js';

        return [
            'css_url' => DEVAWBRENTBK_PLUGIN_URL . 'vendor/air-datepicker/air-datepicker.css',
            'js_url' => DEVAWBRENTBK_PLUGIN_URL . 'vendor/air-datepicker/air-datepicker.js',
            'version' => (string) max(
                file_exists($cssPath) ? (filemtime($cssPath) ?: 0) : 0,
                file_exists($jsPath) ? (filemtime($jsPath) ?: 0) : 0,
                1
            ),
        ];
    }
}

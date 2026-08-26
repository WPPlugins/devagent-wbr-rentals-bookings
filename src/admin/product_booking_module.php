<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Admin;

use Devawbrentbk\RentalsBookings\Contracts\BookingModeResolverInterface;
use Devawbrentbk\RentalsBookings\Domain\BlackoutIndex;

if (! defined('ABSPATH')) {
    exit;
}


final class Devawbrentbk_Product_Booking_Simple extends \WC_Product_Simple
{
        public function get_type(): string
        {
            return 'devawbrentbk_booking_simple';
        }

        /**
         * Keep the custom booking type compatible with WooCommerce checks that expect a native simple product.
         *
         * @param string|array<int, string> $type
         */
        public function is_type($type): bool
        {
            if (is_array($type)) {
                return in_array('devawbrentbk_booking_simple', $type, true) || in_array('simple', $type, true) || parent::is_type($type);
            }

            return $type === 'devawbrentbk_booking_simple' || $type === 'simple' || parent::is_type($type);
        }
}

final class Devawbrentbk_Product_Booking_Variable extends \WC_Product_Variable
{
        public function get_type(): string
        {
            return 'devawbrentbk_booking_variable';
        }

        /**
         * Keep the variation price array shape stable for WooCommerce core.
         *
         * @return array{price: array<int, string>, regular_price: array<int, string>, sale_price: array<int, string>}
         */
        public function get_variation_prices($for_display = false): array
        {
            $prices = parent::get_variation_prices($for_display);

            if (
                is_array($prices)
                && isset($prices['price'], $prices['regular_price'], $prices['sale_price'])
                && is_array($prices['price'])
                && is_array($prices['regular_price'])
                && is_array($prices['sale_price'])
            ) {
                return $prices;
            }

            $fallback = [
                'price' => [],
                'regular_price' => [],
                'sale_price' => [],
            ];

            foreach ($this->get_children() as $child_id) {
                $variation = wc_get_product((int) $child_id);
                if (! $variation instanceof \WC_Product_Variation) {
                    continue;
                }

                if (! $variation->exists() || ! $variation->variation_is_visible() || ! $variation->is_in_stock()) {
                    continue;
                }

                $price = $variation->get_price($for_display ? 'view' : 'edit');
                if ($price === '' || ! is_numeric($price)) {
                    continue;
                }

                $regular_price = $variation->get_regular_price($for_display ? 'view' : 'edit');
                $sale_price = $variation->get_sale_price($for_display ? 'view' : 'edit');

                $fallback['price'][(int) $child_id] = (string) $price;
                $fallback['regular_price'][(int) $child_id] = $regular_price !== '' ? (string) $regular_price : (string) $price;
                $fallback['sale_price'][(int) $child_id] = $sale_price !== '' ? (string) $sale_price : (string) $price;
            }

            return $fallback;
        }

        /**
         * Keep the custom booking type compatible with WooCommerce's native variable template.
         *
         * @return array<string, array<int, string>>
         */
        public function get_variation_attributes(): array
        {
            $attributes = parent::get_variation_attributes();

            return is_array($attributes) ? $attributes : [];
        }

        /**
         * @param string $return
         * @return array<int, mixed>
         */
        public function get_available_variations($return = 'array'): array
        {
            $variations = parent::get_available_variations($return);

            if (is_array($variations) && $variations !== []) {
                return $variations;
            }

            $fallback = [];
            foreach ($this->get_children() as $child_id) {
                $variation = wc_get_product((int) $child_id);
                if (! $variation instanceof \WC_Product_Variation) {
                    continue;
                }

                if (! $variation->exists() || ! $variation->variation_is_visible() || ! $variation->is_in_stock() || $variation->get_price('edit') === '') {
                    continue;
                }

                if ($return === 'objects') {
                    $fallback[] = $variation;
                    continue;
                }

                $available = $this->get_available_variation($variation);
                if (is_array($available)) {
                    $fallback[] = $available;
                }
            }

            return $fallback;
        }

        public function get_default_attributes($context = 'view'): array
        {
            $attributes = parent::get_default_attributes($context);

            return is_array($attributes) ? $attributes : [];
        }

        /**
         * Keep the custom booking type compatible with WooCommerce checks that expect a native variable product.
         *
         * @param string|array<int, string> $type
         */
        public function is_type($type): bool
        {
            if (is_array($type)) {
                return in_array('devawbrentbk_booking_variable', $type, true) || in_array('variable', $type, true) || parent::is_type($type);
            }

            return $type === 'devawbrentbk_booking_variable' || $type === 'variable' || parent::is_type($type);
        }
}

final class ProductBookingModule
{
    private AdminModule $admin_module;

    /**
     * @var array<string, mixed>
     */
    private array $availability_contract;

    private BookingModeResolverInterface $booking_mode_resolver;

    private bool $initialized = false;

    /**
     * @param array<string, mixed> $availability_contract
     */
    public function __construct(
        AdminModule $admin_module,
        array $availability_contract,
        BookingModeResolverInterface $booking_mode_resolver
    ) {
        $this->admin_module = $admin_module;
        $this->availability_contract = $availability_contract;
        $this->booking_mode_resolver = $booking_mode_resolver;
    }

    public function init(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->initialized = true;

        add_filter('product_type_selector', [$this, 'filterProductTypeSelector']);
        add_filter('woocommerce_product_data_tabs', [$this, 'filterWooCommerceProductDataTabs'], 20);
        add_filter('woocommerce_data_stores', [$this, 'filterWooCommerceDataStores']);
        add_filter('woocommerce_product_class', [$this, 'filterProductClass'], 10, 4);
        add_filter('woocommerce_product_type_query', [$this, 'filterProductTypeQuery'], 10, 2);
        add_filter('woocommerce_product_is_in_stock', [$this, 'filterBookingVariableStockStatus'], 10, 2);
        add_filter('woocommerce_get_price_html', [$this, 'filterBookingVariablePriceHtml'], 10, 2);
        add_action('woocommerce_devawbrentbk_booking_simple_add_to_cart', 'woocommerce_simple_add_to_cart', 30);
        add_action('woocommerce_devawbrentbk_booking_variable_add_to_cart', 'woocommerce_variable_add_to_cart', 30);
        add_action('woocommerce_add_to_cart_handler_devawbrentbk_booking_simple', [$this, 'handleBookingSimpleAddToCart']);
        add_action('woocommerce_add_to_cart_handler_devawbrentbk_booking_variable', [$this, 'handleBookingVariableAddToCart']);

        add_action('woocommerce_product_options_general_product_data', [$this, 'renderSimpleProductFields']);
        add_action('woocommerce_process_product_meta', [$this, 'saveProductFields'], 20);
        add_action('save_post_product', [$this, 'persistProductTypeTermFromRequest'], 999, 3);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAdminProductAssets']);
        add_action('admin_notices', [$this, 'renderUnavailableBookingModeNotice']);

        add_action('woocommerce_product_after_variable_attributes', [$this, 'renderVariationFields'], 10, 3);
        add_action('woocommerce_save_product_variation', [$this, 'saveVariationFields'], 10, 2);
    }



    public function renderUnavailableBookingModeNotice(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen instanceof \WP_Screen || $screen->id !== 'product' || ! current_user_can('edit_products')) {
            return;
        }

        $product_id = 0;
        global $post;
        if ($post instanceof \WP_Post && $post->post_type === 'product') {
            $product_id = (int) $post->ID;
        }

        if ($product_id <= 0) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin context used only to locate the product being edited.
            $product_id = isset($_GET['post']) ? absint(wp_unslash($_GET['post'])) : 0;
        }

        if ($product_id <= 0) {
            return;
        }

        $product = wc_get_product($product_id);
        if (! $product instanceof \WC_Product) {
            return;
        }

        $missing_modes = [];
        $resolution = $this->booking_mode_resolver->resolve($product_id, 0);
        if ($resolution->hasExplicitAssignment() && ! $resolution->isAvailable()) {
            $missing_modes[] = $resolution->bookingMode();
        }

        if ($product instanceof \WC_Product_Variable) {
            foreach ($product->get_children() as $variation_id) {
                $variation_resolution = $this->booking_mode_resolver->resolve($product_id, (int) $variation_id);
                if ($variation_resolution->hasExplicitAssignment() && ! $variation_resolution->isAvailable()) {
                    $missing_modes[] = $variation_resolution->bookingMode();
                }
            }
        }

        $missing_modes = array_values(array_unique(array_filter(array_map('sanitize_key', $missing_modes))));
        if ($missing_modes === []) {
            return;
        }

        echo '<div class="notice notice-error"><p>';
        echo esc_html(
            sprintf(
                /* translators: %s: comma-separated booking mode identifiers. */
                __('This booking product uses a booking mode that is not currently available: %s. Restore the add-on that provides this mode before accepting new bookings.', 'devagent-wbr-rentals-bookings'),
                implode(', ', $missing_modes)
            )
        );
        echo '</p></div>';
    }

    /**
     * Enqueue product editor assets through WordPress APIs instead of printing
     * inline admin markup in the admin footer.
     */
    public function enqueueAdminProductAssets(string $hook_suffix): void
    {
        unset($hook_suffix);

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen instanceof \WP_Screen || $screen->id !== 'product') {
            return;
        }

        wp_enqueue_style(
            'devawbrentbk-admin-product',
            DEVAWBRENTBK_PLUGIN_URL . 'assets/css/admin-product.css',
            [],
            DEVAWBRENTBK_VERSION
        );

        wp_enqueue_script(
            'devawbrentbk-admin-product',
            DEVAWBRENTBK_PLUGIN_URL . 'assets/js/admin-product.js',
            ['jquery'],
            DEVAWBRENTBK_VERSION,
            true
        );
    }

    /**
     * Map custom booking product types to the same data stores used by native
     * WooCommerce simple and variable products.
     *
     * @param array<string, string> $stores
     * @return array<string, string>
     */
    public function filterWooCommerceDataStores(array $stores): array
    {
        $stores['product-devawbrentbk_booking_simple'] = $stores['product-simple'] ?? 'WC_Product_Data_Store_CPT';
        $stores['product-devawbrentbk_booking_variable'] = $stores['product-variable'] ?? 'WC_Product_Variable_Data_Store_CPT';

        return $stores;
    }

    public function filterProductTypeSelector(array $types): array
    {
        $ordered = [];

        foreach ($types as $key => $label) {
            $ordered[$key] = $label;

            if ($key === 'simple') {
                $ordered['devawbrentbk_booking_simple'] = _x('Simple booking', 'WooCommerce product type', 'devagent-wbr-rentals-bookings');
            }

            if ($key === 'variable') {
                $ordered['devawbrentbk_booking_variable'] = _x('Variable booking', 'WooCommerce product type', 'devagent-wbr-rentals-bookings');
            }
        }

        if (! isset($ordered['devawbrentbk_booking_simple'])) {
            $ordered['devawbrentbk_booking_simple'] = _x('Simple booking', 'WooCommerce product type', 'devagent-wbr-rentals-bookings');
        }

        if (! isset($ordered['devawbrentbk_booking_variable'])) {
            $ordered['devawbrentbk_booking_variable'] = _x('Variable booking', 'WooCommerce product type', 'devagent-wbr-rentals-bookings');
        }

        return $ordered;
    }

    /**
     * Keep WooCommerce product data tabs compatible with WBR booking product types.
     *
     * Important: this method must preserve WooCommerce's native tab classes. Some
     * WooCommerce versions provide `class` as a string and others as an array. If those
     * classes are discarded, native product types such as simple, grouped, external and
     * variable lose their General/Inventory/Shipping visibility rules.
     *
     * Simple booking stores its settings in the native General panel, so the General tab
     * should not receive a `show_if_booking_*` class. Leaving WooCommerce's default
     * General-tab classes intact prevents native product tabs from being hidden.
     *
     * @param array<string, array<string, mixed>> $tabs
     * @return array<string, array<string, mixed>>
     */
    public function filterWooCommerceProductDataTabs(array $tabs): array
    {
        if (isset($tabs['general']) && is_array($tabs['general'])) {
            $tabs['general']['class'] = $this->mergeTabClasses(
                $this->normalizeTabClasses($tabs['general']['class'] ?? []),
                [
                    'show_if_simple',
                    'show_if_variable',
                    'show_if_external',
                    'show_if_devawbrentbk_booking_simple',
                    'show_if_devawbrentbk_booking_variable',
                ]
            );
        }

        if (isset($tabs['inventory']) && is_array($tabs['inventory'])) {
            $tabs['inventory']['class'] = $this->mergeTabClasses(
                $this->normalizeTabClasses($tabs['inventory']['class'] ?? []),
                ['show_if_devawbrentbk_booking_simple', 'show_if_devawbrentbk_booking_variable']
            );
        }

        if (isset($tabs['shipping']) && is_array($tabs['shipping'])) {
            $tabs['shipping']['class'] = $this->mergeTabClasses(
                $this->normalizeTabClasses($tabs['shipping']['class'] ?? []),
                ['hide_if_devawbrentbk_booking_simple', 'hide_if_devawbrentbk_booking_variable']
            );
        }

        if (isset($tabs['variations']) && is_array($tabs['variations'])) {
            $tabs['variations']['class'] = $this->mergeTabClasses(
                $this->normalizeTabClasses($tabs['variations']['class'] ?? []),
                ['show_if_devawbrentbk_booking_variable']
            );
        }

        return $tabs;
    }

    /**
     * Let WooCommerce resolve WBR custom product types when the product type was
     * assigned programmatically in the current request. This keeps automated QA
     * product creation and admin saves aligned with the real product_type term.
     */
    public function filterProductTypeQuery(string $product_type, int $product_id): string
    {
        if ($product_id <= 0 || $product_type === 'devawbrentbk_booking_simple' || $product_type === 'devawbrentbk_booking_variable') {
            return $product_type;
        }

        $terms = wp_get_object_terms($product_id, 'product_type', ['fields' => 'slugs']);
        if (is_array($terms)) {
            if (in_array('devawbrentbk_booking_simple', $terms, true)) {
                return 'devawbrentbk_booking_simple';
            }

            if (in_array('devawbrentbk_booking_variable', $terms, true)) {
                return 'devawbrentbk_booking_variable';
            }
        }

        return $product_type;
    }

    public function filterProductClass(string $classname, string $product_type, string $post_type = 'product', int $product_id = 0): string
    {
        unset($post_type, $product_id);

        if ($product_type === 'devawbrentbk_booking_simple') {
            return Devawbrentbk_Product_Booking_Simple::class;
        }

        if ($product_type === 'devawbrentbk_booking_variable') {
            return Devawbrentbk_Product_Booking_Variable::class;
        }

        return $classname;
    }

    public function filterBookingVariableStockStatus(bool $is_in_stock, \WC_Product $product): bool
    {
        if (! $this->isBookingVariableProduct($product)) {
            return $is_in_stock;
        }

        if (! $product instanceof \WC_Product_Variable) {
            return $is_in_stock;
        }

        foreach ($product->get_children() as $child_id) {
            $variation = wc_get_product((int) $child_id);
            if (! $variation instanceof \WC_Product_Variation) {
                continue;
            }

            if ($variation->exists() && $variation->variation_is_visible() && $variation->is_in_stock() && $variation->get_price('edit') !== '') {
                return true;
            }
        }

        return $is_in_stock;
    }

    public function filterBookingVariablePriceHtml(string $price_html, \WC_Product $product): string
    {
        if (! $this->isBookingVariableProduct($product)) {
            return $price_html;
        }

        if ($price_html !== '' || ! $product instanceof \WC_Product_Variable) {
            return $price_html;
        }

        $prices = [];
        foreach ($product->get_children() as $child_id) {
            $variation = wc_get_product((int) $child_id);
            if (! $variation instanceof \WC_Product_Variation) {
                continue;
            }

            $price = $variation->get_price('edit');
            if ($price === '' || ! is_numeric($price)) {
                continue;
            }

            $prices[] = (float) $price;
        }

        if ($prices === []) {
            return $price_html;
        }

        $min = min($prices);
        $max = max($prices);

        if ((string) $min === (string) $max) {
            return wc_price($min);
        }

        return wc_format_price_range($min, $max);
    }

    public function handleBookingSimpleAddToCart(string $url = ''): void
    {
        unset($url);

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- WooCommerce add-to-cart request handler.
        $product_id = isset($_REQUEST['add-to-cart']) ? absint(wp_unslash($_REQUEST['add-to-cart'])) : 0;
        $raw_quantity = isset($_REQUEST['quantity']) ? sanitize_text_field(wp_unslash($_REQUEST['quantity'])) : '1';
        $quantity = $raw_quantity === '' ? 1 : wc_stock_amount($raw_quantity);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ($product_id <= 0) {
            return;
        }

        $was_added = WC()->cart instanceof \WC_Cart
            ? WC()->cart->add_to_cart($product_id, $quantity)
            : false;

        if ($was_added) {
            wc_add_to_cart_message([$product_id => $quantity], true);
        }
    }

    public function handleBookingVariableAddToCart(string $url = ''): void
    {
        unset($url);

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- WooCommerce add-to-cart request handler.
        $product_id = isset($_REQUEST['add-to-cart']) ? absint(wp_unslash($_REQUEST['add-to-cart'])) : 0;
        $variation_id = isset($_REQUEST['variation_id']) ? absint(wp_unslash($_REQUEST['variation_id'])) : 0;
        $raw_quantity = isset($_REQUEST['quantity']) ? sanitize_text_field(wp_unslash($_REQUEST['quantity'])) : '1';
        $quantity = $raw_quantity === '' ? 1 : wc_stock_amount($raw_quantity);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ($product_id <= 0) {
            return;
        }

        if ($variation_id <= 0) {
            wc_add_notice(
                sprintf(
                    /* translators: %s: product title */
                    __('Please choose product options before adding %s to the cart.', 'devagent-wbr-rentals-bookings'),
                    get_the_title($product_id)
                ),
                'error'
            );
            return;
        }

        $variation = wc_get_product($variation_id);
        if (! $variation instanceof \WC_Product_Variation || $variation->get_parent_id() !== $product_id) {
            wc_add_notice(__('The selected booking variation is not valid.', 'devagent-wbr-rentals-bookings'), 'error');
            return;
        }

        $variations = [];
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading WooCommerce variation attributes from the add-to-cart request.
        foreach ($_REQUEST as $key => $value) {
            if (! is_string($key) || ! str_starts_with($key, 'attribute_')) {
                continue;
            }

            $variations[wc_clean(wp_unslash($key))] = wc_clean(wp_unslash($value));
        }

        if ($variations === []) {
            foreach ($variation->get_attributes() as $attribute_name => $attribute_value) {
                $variations['attribute_' . sanitize_title($attribute_name)] = (string) $attribute_value;
            }
        }

        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $was_added = WC()->cart instanceof \WC_Cart
            ? WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variations)
            : false;

        if ($was_added) {
            wc_add_to_cart_message([$product_id => $quantity], true);
        }
    }

    public function renderSimpleProductFields(): void
    {
        global $post, $product_object;

        if (! current_user_can((string) ($this->admin_module->capabilities()['product_edit']['panels'] ?? 'edit_products'))) {
            return;
        }

        if (! $post instanceof \WP_Post) {
            return;
        }

        $product_type = $this->resolveStoredBookingProductType($post->ID);
        if ($product_type === '') {
            $product_type = $product_object instanceof \WC_Product ? $product_object->get_type() : 'simple';
        }
        $is_devawbrentbk_booking_variable = $product_type === 'devawbrentbk_booking_variable';

        $simple_visibility_class = $is_devawbrentbk_booking_variable ? ' devawbrentbk-booking-admin-hidden' : '';
        echo '<div class="options_group devawbrentbk-product-booking-simple-fields show_if_devawbrentbk_booking_simple' . esc_attr($simple_visibility_class) . '">';
        echo '<p><strong>' . esc_html__('DevAgent WBR booking settings', 'devagent-wbr-rentals-bookings') . '</strong><br />';
        echo '<span>' . esc_html__('Configure the Lite booking behavior for this booking product. These values are used by the frontend picker and the public availability endpoint.', 'devagent-wbr-rentals-bookings') . '</span></p>';

        echo '<div class="devawbrentbk-product-booking-fields">';
        wp_nonce_field('devawbrentbk_save_product_booking_fields', 'devawbrentbk_product_booking_nonce');
        $this->renderSharedBookingFields($post->ID, false);
        if ($this->shouldRenderPricingPlaceholder($post->ID, 'devawbrentbk_booking_simple')) {
            echo '<p><strong>' . esc_html__('Pricing', 'devagent-wbr-rentals-bookings') . '</strong><br />';
            $this->renderPricingAddonGuidance(false);
            echo '</p>';
        }

        $booking_product = $product_object instanceof \WC_Product ? $product_object : wc_get_product($post->ID);
        do_action(
            'devawbrentbk_product_booking_panel_after',
            $post->ID,
            $product_type,
            $booking_product instanceof \WC_Product ? $booking_product : null
        );

        echo '</div>';
        echo '</div>';

        echo '<div class="options_group devawbrentbk-product-booking-variable-notice show_if_devawbrentbk_booking_variable">';
        echo '<p class="form-field"><strong>' . esc_html__('DevAgent WBR booking variations', 'devagent-wbr-rentals-bookings') . '</strong><br />';
        echo '<span class="description">' . esc_html__('For products using the Variable booking type, booking options are configured inside each variation. The General tab does not contain shared booking options.', 'devagent-wbr-rentals-bookings') . '</span></p>';
        echo '</div>';

    }

    public function saveProductFields(int $product_id): void
    {
        if (! current_user_can((string) ($this->admin_module->capabilities()['product_edit']['save'] ?? 'edit_products'), $product_id)) {
            return;
        }

        if (! isset($_POST['devawbrentbk_product_booking_nonce']) || ! wp_verify_nonce(sanitize_text_field((string) wp_unslash($_POST['devawbrentbk_product_booking_nonce'])), 'devawbrentbk_save_product_booking_fields')) {
            return;
        }

        $product_type = isset($_POST['product-type']) ? sanitize_text_field((string) wp_unslash($_POST['product-type'])) : '';
        if ($product_type === '') {
            $product = wc_get_product($product_id);
            $product_type = $product instanceof \WC_Product ? $product->get_type() : '';
        }

        if ($product_type === 'devawbrentbk_booking_simple') {
            update_post_meta($product_id, '_devawbrentbk_enabled', 'yes');
            update_post_meta($product_id, '_devawbrentbk_booking_product_type', 'devawbrentbk_booking_simple');
            $this->persistProductTypeTerm($product_id, 'devawbrentbk_booking_simple');
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- saveSharedBookingFields() reads and sanitizes only known DevAgent WBR fields.
            $this->saveSharedBookingFields($product_id, wp_unslash($_POST), false);
            $product = wc_get_product($product_id);
            do_action('devawbrentbk_product_booking_saved', $product_id, $product instanceof \WC_Product ? $product : null);
            return;
        }

        if ($product_type === 'devawbrentbk_booking_variable') {
            update_post_meta($product_id, '_devawbrentbk_enabled', 'yes');
            update_post_meta($product_id, '_devawbrentbk_booking_product_type', 'devawbrentbk_booking_variable');
            $this->persistProductTypeTerm($product_id, 'devawbrentbk_booking_variable');
            $this->clearParentOnlyBookingFields($product_id);
            $product = wc_get_product($product_id);
            do_action('devawbrentbk_product_booking_saved', $product_id, $product instanceof \WC_Product ? $product : null);
            return;
        }

        update_post_meta($product_id, '_devawbrentbk_enabled', 'no');
        delete_post_meta($product_id, '_devawbrentbk_booking_product_type');
    }

    public function renderVariationFields(int $loop, array $variation_data, \WP_Post $variation): void
    {
        if (! current_user_can((string) ($this->admin_module->capabilities()['product_edit']['panels'] ?? 'edit_products'), $variation->ID)) {
            return;
        }

        $parent_id = (int) wp_get_post_parent_id($variation->ID);
        $is_devawbrentbk_booking_variable = $this->isBookingVariableProductId($parent_id);
        $visibility_class = $is_devawbrentbk_booking_variable ? '' : ' devawbrentbk-booking-admin-hidden';

        echo '<div class="form-row form-row-full devawbrentbk-variation-booking-fields show_if_devawbrentbk_booking_variable' . esc_attr($visibility_class) . '">';
        echo '<p><strong>' . esc_html__('DevAgent WBR booking settings', 'devagent-wbr-rentals-bookings') . '</strong><br />';
        echo '<span class="description">' . esc_html__('These values apply to this booking variation. Leave numeric fields empty to inherit from the parent product or use global defaults where applicable.', 'devagent-wbr-rentals-bookings') . '</span></p>';
        echo '</div>';

        wp_nonce_field('devawbrentbk_save_variation_booking_fields', 'devawbrentbk_variation_booking_nonce');

        $this->renderVariationNumberField($loop, $variation->ID, '_devawbrentbk_capacity_per_day', __('Capacity per day', 'devagent-wbr-rentals-bookings'), '1', __('Maximum number of units available for the same occupied day. If this value is reduced below bookings already confirmed for some dates, existing bookings are kept. The new capacity only affects future availability checks.', 'devagent-wbr-rentals-bookings'));
        $this->renderVariationNumberField($loop, $variation->ID, '_devawbrentbk_min_units', __('Minimum units', 'devagent-wbr-rentals-bookings'), (string) $this->admin_module->settings()['default_min_units'], __('Minimum number of days or nights required for a valid booking.', 'devagent-wbr-rentals-bookings'));

        if ($this->shouldRenderPricingPlaceholder($variation->ID, 'booking_variation')) {
            echo '<div class="form-row form-row-full devawbrentbk-variation-booking-fields show_if_devawbrentbk_booking_variable' . esc_attr($visibility_class) . '">';
            echo '<p><strong>' . esc_html__('Pricing', 'devagent-wbr-rentals-bookings') . '</strong><br />';
            $this->renderPricingAddonGuidance(true);
            echo '</p>';
            echo '</div>';
        }

        do_action(
            'devawbrentbk_variation_booking_panel_after',
            $loop,
            $variation_data,
            $variation
        );
    }

    public function saveVariationFields(int $variation_id, int $loop): void
    {
        if (! current_user_can((string) ($this->admin_module->capabilities()['product_edit']['save'] ?? 'edit_products'), $variation_id)) {
            return;
        }

        if (! isset($_POST['devawbrentbk_variation_booking_nonce']) || ! wp_verify_nonce(sanitize_text_field((string) wp_unslash($_POST['devawbrentbk_variation_booking_nonce'])), 'devawbrentbk_save_variation_booking_fields')) {
            return;
        }

        $variation_post = get_post($variation_id);
        if (! $variation_post instanceof \WP_Post) {
            return;
        }

        $parent_id = (int) wp_get_post_parent_id($variation_id);
        $is_devawbrentbk_booking_variable = $this->isBookingVariableProductId($parent_id);

        if ($is_devawbrentbk_booking_variable) {
            update_post_meta($variation_id, '_devawbrentbk_enabled', 'yes');
            $payload = [
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by saveSharedBookingFields().
                '_devawbrentbk_capacity_per_day' => isset($_POST['_devawbrentbk_capacity_per_day'][$loop]) ? wp_unslash($_POST['_devawbrentbk_capacity_per_day'][$loop]) : '',
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by saveSharedBookingFields().
                '_devawbrentbk_min_units' => isset($_POST['_devawbrentbk_min_units'][$loop]) ? wp_unslash($_POST['_devawbrentbk_min_units'][$loop]) : '',
            ];
            $this->saveSharedBookingFields($variation_id, $payload, true);
            $variation = wc_get_product($variation_id);
            do_action(
                'devawbrentbk_variation_booking_saved',
                $variation_id,
                $loop,
                $variation instanceof \WC_Product_Variation ? $variation : null
            );
            return;
        }

        $this->clearVariationBookingFields($variation_id);
    }

    public function persistProductTypeTermFromRequest(int $post_id, \WP_Post $post, bool $update): void
    {
        unset($post, $update);

        if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
            return;
        }

        if (! current_user_can('edit_post', $post_id)) {
            return;
        }

        if (! isset($_POST['devawbrentbk_product_booking_nonce']) || ! wp_verify_nonce(sanitize_text_field((string) wp_unslash($_POST['devawbrentbk_product_booking_nonce'])), 'devawbrentbk_save_product_booking_fields')) {
            return;
        }

        $product_type = isset($_POST['product-type']) ? sanitize_key((string) wp_unslash($_POST['product-type'])) : '';
        if ($product_type !== 'devawbrentbk_booking_simple' && $product_type !== 'devawbrentbk_booking_variable') {
            return;
        }

        $this->persistProductTypeTerm($post_id, $product_type);
        update_post_meta($post_id, '_devawbrentbk_enabled', 'yes');
        update_post_meta($post_id, '_devawbrentbk_booking_product_type', $product_type);
    }


    private function persistProductTypeTerm(int $product_id, string $product_type): void
    {
        if ($product_type !== 'devawbrentbk_booking_simple' && $product_type !== 'devawbrentbk_booking_variable') {
            return;
        }

        wp_set_object_terms($product_id, $product_type, 'product_type', false);
        wc_delete_product_transients($product_id);
        \WC_Cache_Helper::invalidate_cache_group('products');
    }

    private function isBookingVariableProduct(\WC_Product $product): bool
    {
        if ($product->get_type() === 'devawbrentbk_booking_variable') {
            return true;
        }

        return $this->resolveStoredBookingProductType($product->get_id()) === 'devawbrentbk_booking_variable';
    }

    private function resolveStoredBookingProductType(int $product_id): string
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

    private function isBookingVariableProductId(int $product_id): bool
    {
        if ($product_id <= 0) {
            return false;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Read-only state while WooCommerce saves the product screen.
        $posted_parent_id = isset($_POST['post_ID']) ? absint(wp_unslash($_POST['post_ID'])) : 0;
        $posted_type = isset($_POST['product-type']) ? sanitize_text_field((string) wp_unslash($_POST['product-type'])) : '';
        if ($posted_parent_id === $product_id && $posted_type !== '') {
            // phpcs:enable WordPress.Security.NonceVerification.Missing
            return $posted_type === 'devawbrentbk_booking_variable';
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $product = wc_get_product($product_id);
        if ($product instanceof \WC_Product && $product->get_type() === 'devawbrentbk_booking_variable') {
            return true;
        }

        return $this->resolveStoredBookingProductType($product_id) === 'devawbrentbk_booking_variable';
    }

    /**
     * Normalize WooCommerce tab classes while preserving native visibility rules.
     *
     * @param mixed $classes
     * @return array<int, string>
     */
    private function normalizeTabClasses(mixed $classes): array
    {
        if (is_string($classes)) {
            $classes = preg_split('/\s+/', trim($classes)) ?: [];
        }

        if (! is_array($classes)) {
            return [];
        }

        $normalized = [];
        foreach ($classes as $class) {
            if (! is_scalar($class)) {
                continue;
            }

            $class = trim((string) $class);
            if ($class === '' || in_array($class, $normalized, true)) {
                continue;
            }

            $normalized[] = $class;
        }

        return $normalized;
    }

    /**
     * @param array<int, string> $current
     * @param array<int, string> $additional
     * @return array<int, string>
     */
    private function mergeTabClasses(array $current, array $additional): array
    {
        $current = $this->normalizeTabClasses($current);

        foreach ($additional as $class) {
            if (! in_array($class, $current, true)) {
                $current[] = $class;
            }
        }

        return $current;
    }

    private function renderPricingAddonGuidance(bool $variation): void
    {
        echo '<span class="description">';

        if ($variation) {
            echo esc_html__('The WooCommerce price of this variation is used as the rate per booking unit and is multiplied by the number of booked days or nights. Flexible and seasonal date-based rates are available through the separate DevAgent WBR — Dynamic Pricing add-on.', 'devagent-wbr-rentals-bookings');
        } else {
            echo esc_html__('The WooCommerce product price is used as the rate per booking unit and is multiplied by the number of booked days or nights. Flexible and seasonal date-based rates are available through the separate DevAgent WBR — Dynamic Pricing add-on.', 'devagent-wbr-rentals-bookings');
        }

        echo '</span>';

        $upgrade_capability = (string) ($this->admin_module->capabilities()['pages']['upgrade'] ?? 'manage_woocommerce');
        if (current_user_can($upgrade_capability)) {
            echo ' <a href="' . esc_url(admin_url('admin.php?page=devawbrentbk-upgrade')) . '">' . esc_html__('View available add-ons', 'devagent-wbr-rentals-bookings') . '</a>';
        }
    }

    private function shouldRenderPricingPlaceholder(int $entity_id, string $context): bool
    {
        /**
         * Allows premium add-ons to replace Lite's pricing placeholders with a real pricing UI.
         *
         * @param bool   $visible   Whether Lite should render its pricing placeholder.
         * @param int    $entity_id Product or variation ID.
         * @param string $context   Context such as devawbrentbk_booking_simple or booking_variation.
         */
        return (bool) apply_filters('devawbrentbk_pricing_placeholder_visible', true, $entity_id, $context);
    }

    private function renderSharedBookingFields(int $entity_id, bool $allow_empty_inheritance): void
    {
        woocommerce_wp_text_input([
            'id' => '_devawbrentbk_capacity_per_day',
            'label' => __('Capacity per day', 'devagent-wbr-rentals-bookings'),
            'type' => 'number',
            'custom_attributes' => [
                'min' => '1',
                'step' => '1',
            ],
            'description' => __('Maximum number of units available for the same occupied day. If this value is reduced below bookings already confirmed for some dates, existing bookings are kept. The new capacity only affects future availability checks.', 'devagent-wbr-rentals-bookings'),
            'desc_tip' => true,
            'value' => $this->metaValue($entity_id, '_devawbrentbk_capacity_per_day', $allow_empty_inheritance ? '' : '1'),
        ]);

        woocommerce_wp_text_input([
            'id' => '_devawbrentbk_min_units',
            'label' => __('Minimum units', 'devagent-wbr-rentals-bookings'),
            'type' => 'number',
            'custom_attributes' => [
                'min' => '1',
                'step' => '1',
            ],
            'description' => __('Minimum number of days or nights required for a valid booking.', 'devagent-wbr-rentals-bookings'),
            'desc_tip' => true,
            'value' => $this->metaValue($entity_id, '_devawbrentbk_min_units', ''),
            'placeholder' => (string) $this->admin_module->settings()['default_min_units'],
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function saveSharedBookingFields(int $entity_id, array $payload, bool $allow_empty_inheritance): void
    {
        $this->persistMetaValue(
            $entity_id,
            '_devawbrentbk_capacity_per_day',
            $this->sanitizePositiveInt($payload['_devawbrentbk_capacity_per_day'] ?? '', 1, $allow_empty_inheritance),
            $allow_empty_inheritance
        );
        $this->persistMetaValue(
            $entity_id,
            '_devawbrentbk_min_units',
            $this->sanitizePositiveInt($payload['_devawbrentbk_min_units'] ?? '', 1, $allow_empty_inheritance),
            $allow_empty_inheritance
        );
    }

    private function clearVariationBookingFields(int $variation_id): void
    {
        foreach (['_devawbrentbk_enabled', '_devawbrentbk_capacity_per_day', '_devawbrentbk_min_units'] as $meta_key) {
            delete_post_meta($variation_id, $meta_key);
        }
    }

    private function clearParentOnlyBookingFields(int $product_id): void
    {
        foreach (['_devawbrentbk_capacity_per_day', '_devawbrentbk_min_units'] as $meta_key) {
            delete_post_meta($product_id, $meta_key);
        }
    }

    private function renderVariationNumberField(int $loop, int $variation_id, string $meta_key, string $label, string $placeholder, string $description, int $minimum = 1): void
    {
        $current = (string) get_post_meta($variation_id, $meta_key, true);

        woocommerce_wp_text_input([
            'id' => $meta_key . '[' . $loop . ']',
            'label' => $label,
            'type' => 'number',
            'wrapper_class' => 'form-row form-row-first devawbrentbk-variation-booking-fields show_if_devawbrentbk_booking_variable',
            'custom_attributes' => [
                'min' => (string) $minimum,
                'step' => '1',
            ],
            'value' => $current,
            'placeholder' => $placeholder,
            'description' => $description,
            'desc_tip' => true,
        ]);
    }

    private function renderVariationCheckboxField(int $loop, int $variation_id, string $meta_key, string $label, string $description): void
    {
        woocommerce_wp_checkbox([
            'id' => $meta_key . '[' . $loop . ']',
            'label' => $label,
            'value' => (string) get_post_meta($variation_id, $meta_key, true),
            'wrapper_class' => 'form-row form-row-full devawbrentbk-variation-booking-fields show_if_devawbrentbk_booking_variable',
            'description' => $description,
            'desc_tip' => true,
        ]);
    }

    private function metaValue(int $entity_id, string $meta_key, string $default): string
    {
        $value = get_post_meta($entity_id, $meta_key, true);
        return $value === '' ? $default : (string) $value;
    }

    private function sanitizeToggle(mixed $value, bool $allow_empty_inheritance): string
    {
        $raw = is_scalar($value) ? (string) $value : '';
        if ($raw === '' && $allow_empty_inheritance) {
            return '';
        }

        return $raw === 'yes' ? 'yes' : 'no';
    }

    private function sanitizePositiveInt(mixed $value, int $minimum, bool $allow_empty_inheritance): string
    {
        $raw = is_scalar($value) ? trim((string) $value) : '';
        if ($raw === '' && $allow_empty_inheritance) {
            return '';
        }

        $sanitized = max($minimum, absint($raw));
        return (string) $sanitized;
    }

    private function sanitizeNonNegativeInt(mixed $value, bool $allow_empty_inheritance): string
    {
        $raw = is_scalar($value) ? trim((string) $value) : '';
        if ($raw === '' && $allow_empty_inheritance) {
            return '';
        }

        return (string) absint($raw);
    }

    /**
     * @return array<int, array<string, mixed>>|string
     */
    private function sanitizeBlackouts(mixed $value, bool $allow_empty_inheritance): array|string
    {
        $sanitized = CalendarBookingsModule::sanitizeBlackoutsRows($value);
        if ($allow_empty_inheritance && $sanitized === []) {
            return '';
        }

        return $sanitized;
    }

    private function persistMetaValue(int $entity_id, string $meta_key, mixed $value, bool $allow_empty_inheritance): void
    {
        if ($allow_empty_inheritance && $value === '') {
            delete_post_meta($entity_id, $meta_key);
            return;
        }

        update_post_meta($entity_id, $meta_key, $value);
    }
}
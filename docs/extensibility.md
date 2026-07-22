# DevAgent WBR extensibility contract — version 1.1.0

DevAgent WBR 1.1.0 keeps all 1.0.0 public hooks and adds the following stable surfaces. Add-ons must prefix and sanitize their own data, verify their own nonces and capabilities, and avoid relying on private classes or undocumented markup.

## Register a Settings tab

```php
add_action('devawbrentbk_admin_register', function ($registry): void {
    $registry->add('tabs', 'devawbrprice.settings.tabs.pricing', [
        'page_id' => 'devawbrentbk.settings.page',
        'slug' => 'pricing',
        'label' => __('Pricing', 'devagent-wbr-dynamic-pricing'),
        'priority' => 30,
        'capability' => 'manage_woocommerce',
        'render_mode' => 'callback',
        'renderer' => 'devawbrprice_render_settings_tab',
        'form' => [
            'enabled' => true,
            'option_group' => 'devawbrprice_settings_group',
            'submit_label' => __('Save pricing settings', 'devagent-wbr-dynamic-pricing'),
        ],
    ]);
});

function devawbrprice_render_settings_tab($registry, $admin_module, array $tab): void {
    unset($registry, $admin_module, $tab);
    echo '<p>' . esc_html__('Add-on-owned fields go here.', 'devagent-wbr-dynamic-pricing') . '</p>';
}
```

The add-on must register and sanitize its own option, for example `devawbrprice_settings`. It must not place add-on fields inside `devawbrentbk_settings`.

## Register a renderable block

```php
add_action('devawbrentbk_admin_register', function ($registry): void {
    $registry->add('renderable_blocks', 'devawbrprice.licenses.status', [
        'page_id' => 'devawbrentbk.settings.page',
        'tab_id' => 'devawbrentbk.settings.tabs.licenses',
        'priority' => 10,
        'capability' => 'manage_woocommerce',
        'renderer' => static function (): void {
            echo '<div class="card"><p>' . esc_html__('License status', 'devagent-wbr-dynamic-pricing') . '</p></div>';
        },
    ]);
});
```

A valid block contributed to the reserved Licenses tab makes that tab visible automatically.

## Register scoped admin assets

```php
add_action('devawbrentbk_admin_register', function ($registry): void {
    $registry->add('admin_assets', 'devawbrprice.admin.assets.settings', [
        'page_id' => 'devawbrentbk.settings.page',
        'tab_id' => 'devawbrprice.settings.tabs.pricing',
        'priority' => 20,
        'callback' => static function (): void {
            wp_enqueue_script('devawbrprice-admin-settings');
        },
    ]);
});
```

Using WordPress `admin_enqueue_scripts` directly remains supported.

## Declare an extension manifest

```php
add_filter('devawbrentbk_extensions', function (array $extensions): array {
    $extensions[] = [
        'id' => 'devawbrprice',
        'slug' => 'devagent-wbr-dynamic-pricing',
        'name' => 'DevAgent WBR — Dynamic Pricing',
        'version' => '1.0.0',
        'plugin_file' => 'devagent-wbr-dynamic-pricing/devagent-wbr-dynamic-pricing.php',
        'requires_base' => '1.1.0',
        'description' => 'Dynamic booking pricing rules.',
        'status' => 'active',
        'manage_url' => admin_url('admin.php?page=devawbrentbk-settings&tab=pricing'),
        'documentation_url' => 'https://example.com/docs',
        'support_url' => 'https://example.com/support',
    ];

    return $extensions;
});
```

Required fields are `id`, `slug`, `name`, and `version`. Invalid manifests are ignored safely. Allowed statuses are `active`, `inactive`, `incompatible`, and `error`.

## Product and variation editor hooks

```php
add_action('devawbrentbk_product_booking_panel_after', function (int $product_id, string $product_type, $product): void {
    // Render fields for the booking-simple product panel.
}, 10, 3);

add_action('devawbrentbk_product_booking_saved', function (int $product_id, $product): void {
    // Verify the add-on nonce and save only add-on-owned metadata.
}, 10, 2);

add_action('devawbrentbk_variation_booking_panel_after', function (int $loop, array $variation_data, $variation): void {
    // Render fields for this booking variation.
}, 10, 3);

add_action('devawbrentbk_variation_booking_saved', function (int $variation_id, int $loop, $variation): void {
    // Verify the add-on nonce and save this variation's add-on metadata.
}, 10, 3);
```

## Frontend booking surface and JavaScript event

```php
add_action('devawbrentbk_frontend_booking_surface_after', function (int $product_id, bool $requires_variation): void {
    echo '<div class="devawbrprice-price-preview" aria-live="polite"></div>';
}, 10, 2);
```

```js
document.addEventListener('devawbrentbk_booking_selection_changed', function (event) {
    var detail = event.detail;
    // detail: productId, variationId, startDate, endDate,
    // billingMode, units, quantity, valid and source.
});
```

The event bubbles from the relevant `.devawbrentbk-booking-surface`. It does not contain price data and does not make network requests.

## Extend pricing

```php
add_filter('devawbrentbk_pricing_calculate', function (float $calculated, float $base_price, int $units, array $context): float {
    return $calculated; // Complete reservation price for one product unit.
}, 10, 4);

add_action('devawbrentbk_pricing_calculated', function (float $calculated, float $base_price, int $units, array $context): void {
    // Observe the final non-negative price without replacing it.
}, 10, 4);
```

The stable context includes `cart_item_key`, `product_id`, `variation_id`, `booking_payload`, `cart_item`, and `quantity`. WooCommerce applies line quantity after the per-unit reservation price is set.

## Extend cart, session and order persistence

```php
add_filter('devawbrentbk_booking_cart_item_data', function (array $cart_item_data, array $payload, int $product_id, int $variation_id, int $quantity): array {
    $cart_item_data['devawbrprice_pricing_snapshot'] = [];
    return $cart_item_data;
}, 10, 5);

add_filter('devawbrentbk_booking_cart_item_from_session', function (array $cart_item, array $session_values, string $cart_item_key): array {
    if (isset($session_values['devawbrprice_pricing_snapshot'])) {
        $cart_item['devawbrprice_pricing_snapshot'] = $session_values['devawbrprice_pricing_snapshot'];
    }
    return $cart_item;
}, 10, 3);

add_action('devawbrentbk_booking_order_item_created', function ($item, string $cart_item_key, array $values, $order, array $payload): void {
    if (isset($values['devawbrprice_pricing_snapshot'])) {
        $item->add_meta_data('_devawbrprice_pricing_snapshot', $values['devawbrprice_pricing_snapshot'], true);
    }
}, 10, 5);
```

The base plugin never copies or interprets add-on-owned keys and does not add them to `BookingMetaContract`.

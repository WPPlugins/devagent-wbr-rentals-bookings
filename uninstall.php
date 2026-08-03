<?php
/**
 * DevAgent WBR uninstall handler.
 *
 * The plugin keeps all data by default. When the site owner explicitly selects
 * the cleanup option in DevAgent WBR settings, uninstall removes plugin settings,
 * cache entries and product-level booking rules while preserving WooCommerce
 * orders and order item booking metadata.
 *
 * @package Devawbrentbk_RentalsBookings
 */

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Run uninstall cleanup for the current site.
 */
function devawbrentbk_uninstall_current_site(): void
{
    $settings = get_option('devawbrentbk_settings', []);
    if (! is_array($settings) || ($settings['uninstall_behavior'] ?? 'keep') !== 'delete_plugin_data') {
        return;
    }

    devawbrentbk_uninstall_convert_booking_product_types();
    devawbrentbk_uninstall_delete_product_booking_meta();
    devawbrentbk_uninstall_delete_plugin_options();
}

/**
 * Convert custom booking product types back to native WooCommerce product types.
 *
 * Simple booking products become simple products. Variable booking products
 * become variable products. Variations and WooCommerce order data are preserved.
 */
function devawbrentbk_uninstall_convert_booking_product_types(): void
{
    if (! taxonomy_exists('product_type')) {
        return;
    }

    $type_map = [
        'devawbrentbk_booking_simple'   => 'simple',
        'devawbrentbk_booking_variable' => 'variable',
    ];

    foreach ($type_map as $custom_type => $native_type) {
        $product_ids = get_posts([
            'post_type'              => 'product',
            'post_status'            => 'any',
            'fields'                 => 'ids',
            'posts_per_page'         => -1,
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One-time uninstall cleanup for plugin-owned product types.
            'tax_query'              => [
                [
                    'taxonomy' => 'product_type',
                    'field'    => 'slug',
                    'terms'    => [$custom_type],
                ],
            ],
        ]);

        foreach ($product_ids as $product_id) {
            wp_set_object_terms((int) $product_id, $native_type, 'product_type', false);

            if (function_exists('wc_delete_product_transients')) {
                wc_delete_product_transients((int) $product_id);
            }
        }
    }

    foreach (array_keys($type_map) as $custom_type) {
        $term = get_term_by('slug', $custom_type, 'product_type');
        if ($term && ! is_wp_error($term)) {
            wp_delete_term((int) $term->term_id, 'product_type');
        }
    }
}

/**
 * Delete only product and variation metadata created by DevAgent WBR.
 *
 * Order item metadata is intentionally not deleted so WooCommerce sales and
 * booking details stored on historical orders remain intact.
 */
function devawbrentbk_uninstall_delete_product_booking_meta(): void
{
    global $wpdb;

    $meta_like = $wpdb->esc_like('_devawbrentbk_') . '%';

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cleanup is only performed during uninstall after explicit user opt-in.
    $wpdb->query(
        $wpdb->prepare(
            "DELETE pm FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE p.post_type IN ('product', 'product_variation')
            AND pm.meta_key LIKE %s",
            $meta_like
        )
    );
}

/**
 * Delete options and transient rows owned by DevAgent WBR.
 */
function devawbrentbk_uninstall_delete_plugin_options(): void
{
    global $wpdb;

    delete_option('devawbrentbk_settings');
    delete_option('devawbrentbk_availability_cache_global_version');

    $option_prefixes = [
        'devawbrentbk_availability_cache_version_',
        '_transient_devawbrentbk_',
        '_transient_timeout_devawbrentbk_',
    ];

    foreach ($option_prefixes as $prefix) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cleanup is only performed during uninstall after explicit user opt-in.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like($prefix) . '%'
            )
        );
    }
}

if (is_multisite()) {
    $devawbrentbk_site_ids = get_sites([
        'fields' => 'ids',
        'number' => 0,
    ]);

    foreach ($devawbrentbk_site_ids as $devawbrentbk_site_id) {
        switch_to_blog((int) $devawbrentbk_site_id);
        devawbrentbk_uninstall_current_site();
        restore_current_blog();
    }
} else {
    devawbrentbk_uninstall_current_site();
}

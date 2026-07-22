<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

final class AdminSurfaceContract
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'registry_types' => [
                'menus',
                'submenus',
                'tabs',
                'sections',
                'settings_groups',
                'fields',
                'commands',
                'renderable_blocks',
                'admin_assets',
                'premium_placeholders',
                'addon_hooks',
            ],
            'registry_operations' => [
                'add',
                'remove',
                'replace',
                'reorder',
                'hide_show',
                'disable_placeholder',
            ],
            'schemas' => [
                'tabs' => [
                    'id' => 'registry identifier',
                    'page_id' => 'registry page identifier',
                    'slug' => 'URL-safe tab slug',
                    'label' => 'display label',
                    'priority' => 'integer',
                    'capability' => 'WordPress capability',
                    'visible' => 'boolean',
                    'enabled' => 'boolean',
                    'render_mode' => 'core|callback|blocks',
                    'renderer' => 'callable|null',
                    'form' => [
                        'enabled' => 'boolean',
                        'option_group' => 'registered Settings API group',
                        'submit_label' => 'button label',
                    ],
                ],
                'renderable_blocks' => [
                    'id' => 'registry identifier',
                    'page_id' => 'optional page identifier',
                    'tab_id' => 'optional tab identifier',
                    'section_id' => 'optional section identifier',
                    'priority' => 'integer',
                    'capability' => 'WordPress capability',
                    'visible' => 'boolean',
                    'enabled' => 'boolean',
                    'renderer' => 'callable',
                ],
                'admin_assets' => [
                    'id' => 'registry identifier',
                    'page_id' => 'optional page identifier',
                    'tab_id' => 'optional tab identifier',
                    'screen_ids' => 'string[]',
                    'priority' => 'integer',
                    'callback' => 'callable',
                    'visible' => 'boolean',
                    'enabled' => 'boolean',
                ],
            ],
            'capabilities' => [
                'pages' => [
                    'default' => 'manage_woocommerce',
                    'settings' => 'manage_woocommerce',
                    'calendar' => 'manage_woocommerce',
                    'logs' => 'manage_woocommerce',
                    'upgrade' => 'manage_woocommerce',
                ],
                'actions' => [
                    'manage_settings' => 'manage_woocommerce',
                    'manage_blackouts' => 'manage_woocommerce',
                    'view_calendar' => 'manage_woocommerce',
                    'invalidate_cache_all' => 'manage_woocommerce',
                    'invalidate_cache_product' => 'manage_woocommerce',
                ],
                'product_edit' => [
                    'panels' => 'edit_products',
                    'save' => 'edit_products',
                ],
            ],
            'decisions' => [
                'capability_rationale' => 'WooCommerce-centric admin pages and actions use manage_woocommerce. Product edit surfaces use edit_products because they belong to the product editor.',
            ],
        ];
    }
}

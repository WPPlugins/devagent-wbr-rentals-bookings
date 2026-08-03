<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Admin;

if (! defined('ABSPATH')) {
    exit;
}

final class AdminDefinitions
{
    /**
     * @param array<string, mixed> $surface_contract
     */
    public static function register(AdminRegistry $registry, array $surface_contract): void
    {
        $capabilities = $surface_contract['capabilities'];

        $registry->add('menus', 'devawbrentbk.admin.menu.root', [
            'page_title'                 => __('DevAgent WBR', 'devagent-wbr-rentals-bookings'),
            'menu_title'                 => __('DevAgent WBR', 'devagent-wbr-rentals-bookings'),
            'capability'                 => $capabilities['pages']['default'],
            'menu_slug'                  => 'devagent-wbr-rentals-bookings',
            'default_page_id'            => 'devawbrentbk.settings.page',
            'default_submenu_page_title' => __('Settings', 'devagent-wbr-rentals-bookings'),
            'default_submenu_menu_title' => __('Settings', 'devagent-wbr-rentals-bookings'),
            'position'                   => 56,
            'icon'                       => 'dashicons-calendar-alt',
        ]);

        $registry->add('submenus', 'devawbrentbk.admin.submenu.settings', [
            'parent'      => 'devawbrentbk.admin.menu.root',
            'page_title'  => __('Settings', 'devagent-wbr-rentals-bookings'),
            'menu_title'  => __('Settings', 'devagent-wbr-rentals-bookings'),
            'capability'  => $capabilities['pages']['settings'],
            'menu_slug'   => 'devawbrentbk-settings',
            'page_id'     => 'devawbrentbk.settings.page',
        ]);

        $registry->add('submenus', 'devawbrentbk.admin.submenu.calendar', [
            'parent'      => 'devawbrentbk.admin.menu.root',
            'page_title'  => __('Calendar / Bookings', 'devagent-wbr-rentals-bookings'),
            'menu_title'  => __('Calendar / Bookings', 'devagent-wbr-rentals-bookings'),
            'capability'  => $capabilities['pages']['calendar'],
            'menu_slug'   => 'devawbrentbk-calendar',
            'page_id'     => 'devawbrentbk.calendar.page',
        ]);

        $registry->add('submenus', 'devawbrentbk.admin.submenu.logs', [
            'parent'      => 'devawbrentbk.admin.menu.root',
            'page_title'  => __('Logs', 'devagent-wbr-rentals-bookings'),
            'menu_title'  => __('Logs', 'devagent-wbr-rentals-bookings'),
            'capability'  => $capabilities['pages']['logs'],
            'menu_slug'   => 'devawbrentbk-logs',
            'page_id'     => 'devawbrentbk.logs.page',
        ]);

        $registry->add('submenus', 'devawbrentbk.admin.submenu.upgrade', [
            'parent'      => 'devawbrentbk.admin.menu.root',
            'page_title'  => __('Upgrade / Add-ons', 'devagent-wbr-rentals-bookings'),
            'menu_title'  => __('Upgrade / Add-ons', 'devagent-wbr-rentals-bookings'),
            'capability'  => $capabilities['pages']['upgrade'],
            'menu_slug'   => 'devawbrentbk-upgrade',
            'page_id'     => 'devawbrentbk.upgrade.page',
        ]);

        $registry->add('tabs', 'devawbrentbk.settings.tabs.general', [
            'page_id' => 'devawbrentbk.settings.page',
            'slug' => 'general',
            'label' => __('General', 'devagent-wbr-rentals-bookings'),
            'priority' => 10,
            'capability' => $capabilities['pages']['settings'],
            'render_mode' => 'core',
            'form' => [
                'enabled' => true,
                'option_group' => 'devawbrentbk_settings_group',
                'submit_label' => __('Save settings', 'devagent-wbr-rentals-bookings'),
            ],
        ]);

        $registry->add('tabs', 'devawbrentbk.settings.tabs.frontend', [
            'page_id' => 'devawbrentbk.settings.page',
            'slug' => 'frontend',
            'label' => __('Frontend', 'devagent-wbr-rentals-bookings'),
            'priority' => 20,
            'capability' => $capabilities['pages']['settings'],
            'render_mode' => 'core',
            'form' => [
                'enabled' => true,
                'option_group' => 'devawbrentbk_settings_group',
                'submit_label' => __('Save settings', 'devagent-wbr-rentals-bookings'),
            ],
        ]);

        $registry->add('tabs', 'devawbrentbk.settings.tabs.licenses', [
            'page_id' => 'devawbrentbk.settings.page',
            'slug' => 'licenses',
            'label' => __('Licenses', 'devagent-wbr-rentals-bookings'),
            'priority' => 100,
            'capability' => $capabilities['pages']['settings'],
            'visible' => false,
            'auto_visible_when_contributed' => true,
            'render_mode' => 'blocks',
            'form' => [
                'enabled' => false,
                'option_group' => '',
                'submit_label' => '',
            ],
        ]);

        $registry->add('tabs', 'devawbrentbk.settings.tabs.advanced', [
            'page_id' => 'devawbrentbk.settings.page',
            'slug' => 'advanced',
            'label' => __('Advanced', 'devagent-wbr-rentals-bookings'),
            'priority' => 90,
            'capability' => $capabilities['pages']['settings'],
            'visible' => false,
            'render_mode' => 'blocks',
        ]);

        $registry->add('tabs', 'devawbrentbk.calendar.tabs.month', [
            'page_id' => 'devawbrentbk.calendar.page',
            'label'   => __('Month', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('tabs', 'devawbrentbk.calendar.tabs.list', [
            'page_id' => 'devawbrentbk.calendar.page',
            'label'   => __('List', 'devagent-wbr-rentals-bookings'),
            'visible' => false,
        ]);

        $registry->add('tabs', 'devawbrentbk.upgrade.tabs.addons', [
            'page_id' => 'devawbrentbk.upgrade.page',
            'label'   => __('Add-ons', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('tabs', 'devawbrentbk.upgrade.tabs.pro', [
            'page_id' => 'devawbrentbk.upgrade.page',
            'label'   => __('DevAgent WBR Pro', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.settings.general.section.billing_mode', [
            'tab_id' => 'devawbrentbk.settings.tabs.general',
            'label'  => __('Billing mode', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.settings.general.section.defaults', [
            'tab_id' => 'devawbrentbk.settings.tabs.general',
            'label'  => __('Defaults', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.settings.general.section.order_blocking', [
            'tab_id' => 'devawbrentbk.settings.tabs.general',
            'label'  => __('Blocked order statuses', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.settings.frontend.section.datepicker', [
            'tab_id' => 'devawbrentbk.settings.tabs.frontend',
            'label'  => __('Datepicker', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.settings.frontend.section.remaining_availability', [
            'tab_id' => 'devawbrentbk.settings.tabs.frontend',
            'label'  => __('Remaining availability', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.calendar.month.section.filters', [
            'tab_id' => 'devawbrentbk.calendar.tabs.month',
            'label'  => __('Filters', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.calendar.month.section.calendar', [
            'tab_id' => 'devawbrentbk.calendar.tabs.month',
            'label'  => __('Calendar', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.calendar.month.section.legend', [
            'tab_id' => 'devawbrentbk.calendar.tabs.month',
            'label'  => __('Legend', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.calendar.month.section.day_rules', [
            'tab_id' => 'devawbrentbk.calendar.tabs.month',
            'label'  => __('Day rules', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.logs.section.placeholder', [
            'page_id' => 'devawbrentbk.logs.page',
            'label'   => __('Logs placeholder', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.upgrade.section.addons', [
            'page_id' => 'devawbrentbk.upgrade.page',
            'label'   => __('Add-ons', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('sections', 'devawbrentbk.upgrade.section.placeholder', [
            'page_id' => 'devawbrentbk.upgrade.page',
            'label'   => __('Upgrade placeholder', 'devagent-wbr-rentals-bookings'),
        ]);

        $registry->add('settings_groups', 'devawbrentbk.settings_group.general', [
            'page_id' => 'devawbrentbk.settings.page',
            'option'  => 'devawbrentbk_settings',
        ]);

        $registry->add('settings_groups', 'devawbrentbk.settings_group.frontend', [
            'page_id' => 'devawbrentbk.settings.page',
            'option'  => 'devawbrentbk_settings',
        ]);

        $registry->add('settings_groups', 'devawbrentbk.settings_group.advanced', [
            'page_id' => 'devawbrentbk.settings.page',
            'option'  => 'devawbrentbk_settings',
            'visible' => false,
        ]);

        $field_ids = [
            'devawbrentbk.settings.field.billing_mode',
            'devawbrentbk.settings.field.default_min_units',
            'devawbrentbk.settings.field.blocked_order_statuses',
            'devawbrentbk.settings.field.uninstall_behavior',
            'devawbrentbk.settings.field.show_remaining_availability',
            'devawbrentbk.settings.field.show_quantity_selector',
            'devawbrentbk.settings.field.resource_label_singular',
            'devawbrentbk.settings.field.resource_label_plural',
        ];

        foreach ($field_ids as $field_id) {
            $registry->add('fields', $field_id, [
                'settings_group' => str_contains($field_id, 'resource_label') || str_contains($field_id, 'show_remaining') || str_contains($field_id, 'show_quantity')
                    ? 'devawbrentbk.settings_group.frontend'
                    : 'devawbrentbk.settings_group.general',
            ]);
        }

        $registry->add('commands', 'devawbrentbk.commands.cache.invalidate_all', [
            'capability' => $capabilities['actions']['invalidate_cache_all'],
        ]);

        $registry->add('commands', 'devawbrentbk.commands.cache.invalidate_product', [
            'capability' => $capabilities['actions']['invalidate_cache_product'],
        ]);

        $registry->add('renderable_blocks', 'devawbrentbk.blocks.notice.premium_placeholder', [
            'section_id' => 'devawbrentbk.upgrade.section.placeholder',
        ]);
        $registry->add('renderable_blocks', 'devawbrentbk.blocks.settings.billing_mode_help', [
            'section_id' => 'devawbrentbk.settings.general.section.billing_mode',
        ]);
        $registry->add('renderable_blocks', 'devawbrentbk.blocks.calendar.filters', [
            'section_id' => 'devawbrentbk.calendar.month.section.filters',
        ]);
        $registry->add('renderable_blocks', 'devawbrentbk.blocks.calendar.month_view', [
            'section_id' => 'devawbrentbk.calendar.month.section.calendar',
        ]);
        $registry->add('renderable_blocks', 'devawbrentbk.blocks.calendar.legend', [
            'section_id' => 'devawbrentbk.calendar.month.section.legend',
        ]);
        $registry->add('renderable_blocks', 'devawbrentbk.blocks.upgrade.addons_grid', [
            'section_id' => 'devawbrentbk.upgrade.section.addons',
        ]);

        $registry->add('admin_assets', 'devawbrentbk.admin_assets.core', [
            'priority' => 5,
            'visible' => true,
            'enabled' => true,
        ]);
        $registry->add('admin_assets', 'devawbrentbk.admin_assets.settings', [
            'page_id' => 'devawbrentbk.settings.page',
            'priority' => 10,
            'visible' => true,
            'enabled' => true,
            'callback' => static function (): void {
                wp_enqueue_style(
                    'devawbrentbk-admin-settings',
                    DEVAWBRENTBK_PLUGIN_URL . 'assets/css/admin-settings.css',
                    [],
                    DEVAWBRENTBK_VERSION
                );

                wp_enqueue_script(
                    'devawbrentbk-admin-settings',
                    DEVAWBRENTBK_PLUGIN_URL . 'assets/js/admin-settings.js',
                    [],
                    DEVAWBRENTBK_VERSION,
                    true
                );
            },
        ]);
        $registry->add('admin_assets', 'devawbrentbk.admin_assets.upgrade', [
            'page_id' => 'devawbrentbk.upgrade.page',
            'priority' => 10,
            'visible' => true,
            'enabled' => true,
            'callback' => static function (): void {
                wp_enqueue_style(
                    'devawbrentbk-admin-settings',
                    DEVAWBRENTBK_PLUGIN_URL . 'assets/css/admin-settings.css',
                    [],
                    DEVAWBRENTBK_VERSION
                );
            },
        ]);

        $registry->add('admin_assets', 'devawbrentbk.admin_assets.calendar', [
            'page_id' => 'devawbrentbk.calendar.page',
            'priority' => 10,
            'visible' => true,
            'enabled' => true,
            'callback' => static function (): void {
                wp_enqueue_style(
                    'devawbrentbk-admin-calendar',
                    DEVAWBRENTBK_PLUGIN_URL . 'assets/css/admin-calendar.css',
                    [],
                    DEVAWBRENTBK_VERSION
                );
            },
        ]);
        $registry->add('premium_placeholders', 'devawbrentbk.premium.logs', [
            'page_id'  => 'devawbrentbk.logs.page',
            'enabled'  => true,
            'message'  => __('Logging is available in a premium extension.', 'devagent-wbr-rentals-bookings'),
        ]);
        $registry->add('premium_placeholders', 'devawbrentbk.premium.upgrade', [
            'page_id'  => 'devawbrentbk.upgrade.page',
            'enabled'  => true,
            'message'  => __('Upgrade surfaces are extension-ready.', 'devagent-wbr-rentals-bookings'),
        ]);
        $registry->add('premium_placeholders', 'devawbrentbk.premium.calendar.list_view', [
            'page_id'  => 'devawbrentbk.calendar.page',
            'enabled'  => true,
            'message'  => __('The list calendar view can be provided by add-ons.', 'devagent-wbr-rentals-bookings'),
        ]);

        $addon_hook_ids = [
            'devawbrentbk_addon_hooks_settings_after_general',
            'devawbrentbk_addon_hooks_settings_after_frontend',
            'devawbrentbk_addon_hooks_calendar_after_filters',
            'devawbrentbk_addon_hooks_calendar_after_calendar',
            'devawbrentbk_addon_hooks_upgrade_top',
            'devawbrentbk_addon_hooks_upgrade_bottom',
        ];

        foreach ($addon_hook_ids as $hook_id) {
            $registry->add('addon_hooks', $hook_id, []);
        }
    }
}

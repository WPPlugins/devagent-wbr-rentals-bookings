<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Admin;

if (! defined('ABSPATH')) {
    exit;
}

final class AdminModule
{
    private const OPTION_KEY = 'devawbrentbk_settings';

    private AdminRegistry $registry;

    /**
     * @var array<string, mixed>
     */
    private array $surface_contract;

    private bool $initialized = false;

    /**
     * @var array<string, string>
     */
    private array $page_map = [];

    /**
     * @param array<string, mixed> $surface_contract
     */
    public function __construct(AdminRegistry $registry, array $surface_contract)
    {
        $this->registry         = $registry;
        $this->surface_contract = $surface_contract;
    }

    public function init(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->initialized = true;

        AdminDefinitions::register($this->registry, $this->surface_contract);

        /**
         * Allow extensions to contribute admin nodes through the registry.
         */
        do_action('devawbrentbk_admin_register', $this->registry, $this->surface_contract);

        add_action('admin_menu', [$this, 'registerAdminMenu']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAdminAssets']);
    }


    /**
     * Enqueue admin assets through WordPress APIs instead of printing raw
     * inline admin markup from rendered page output.
     */
    public function enqueueAdminAssets(string $hook_suffix): void
    {
        unset($hook_suffix);

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen instanceof \WP_Screen) {
            return;
        }

        if (! in_array($screen->id, ['toplevel_page_devagent-wbr-rentals-bookings', 'devagent-wbr-rentals-bookings_page_devawbrentbk-settings'], true)) {
            return;
        }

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
    }

    public function registry(): AdminRegistry
    {
        return $this->registry;
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return $this->getSettings();
    }

    public function optionKey(): string
    {
        return self::OPTION_KEY;
    }

    /**
     * @return array<string, mixed>
     */
    public function capabilities(): array
    {
        return isset($this->surface_contract['capabilities']) && is_array($this->surface_contract['capabilities'])
            ? $this->surface_contract['capabilities']
            : [];
    }

    public function hasRegistryNode(string $type, string $id): bool
    {
        return is_array($this->registry->get($type, $id));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function registryNode(string $type, string $id): ?array
    {
        $node = $this->registry->get($type, $id);

        return is_array($node) ? $node : null;
    }

    public function registerAdminMenu(): void
    {
        $menus = $this->registry->allOfType('menus');

        foreach ($menus as $menu) {
            if (! $this->isNodeVisible($menu)) {
                continue;
            }

            $default_page_id = (string) ($menu['default_page_id'] ?? '');
            $menu_slug       = (string) ($menu['menu_slug'] ?? '');

            if ($menu_slug === '' || $default_page_id === '') {
                continue;
            }

            add_menu_page(
                (string) ($menu['page_title'] ?? __('DevAgent WBR', 'devagent-wbr-rentals-bookings')),
                (string) ($menu['menu_title'] ?? __('DevAgent WBR', 'devagent-wbr-rentals-bookings')),
                (string) ($menu['capability'] ?? 'manage_woocommerce'),
                $menu_slug,
                function () use ($default_page_id): void {
                    $this->renderPage($default_page_id);
                },
                (string) ($menu['icon'] ?? 'dashicons-calendar-alt'),
                (int) ($menu['position'] ?? 56)
            );

            $this->page_map[$menu_slug] = $default_page_id;

            add_submenu_page(
                $menu_slug,
                (string) ($menu['default_submenu_page_title'] ?? $menu['page_title'] ?? __('Settings', 'devagent-wbr-rentals-bookings')),
                (string) ($menu['default_submenu_menu_title'] ?? __('Settings', 'devagent-wbr-rentals-bookings')),
                (string) ($menu['capability'] ?? 'manage_woocommerce'),
                $menu_slug
            );
        }

        $submenus = $this->registry->allOfType('submenus');

        foreach ($submenus as $submenu) {
            if (! $this->isNodeVisible($submenu)) {
                continue;
            }

            $parent_id = (string) ($submenu['parent'] ?? '');
            $parent    = $this->registry->get('menus', $parent_id);
            if ($parent === null) {
                continue;
            }

            $parent_slug    = (string) ($parent['menu_slug'] ?? '');
            $parent_default = (string) ($parent['default_page_id'] ?? '');
            $menu_slug      = (string) ($submenu['menu_slug'] ?? '');
            $page_id        = (string) ($submenu['page_id'] ?? '');

            if ($parent_slug === '' || $menu_slug === '' || $page_id === '' || $menu_slug === $parent_slug) {
                continue;
            }

            if ($page_id === $parent_default) {
                continue;
            }

            add_submenu_page(
                $parent_slug,
                (string) ($submenu['page_title'] ?? __('DevAgent WBR', 'devagent-wbr-rentals-bookings')),
                (string) ($submenu['menu_title'] ?? __('DevAgent WBR', 'devagent-wbr-rentals-bookings')),
                (string) ($submenu['capability'] ?? 'manage_woocommerce'),
                $menu_slug,
                function () use ($page_id): void {
                    $this->renderPage($page_id);
                }
            );

            $this->page_map[$menu_slug] = $page_id;
        }
    }

    public function registerSettings(): void
    {
        register_setting(
            'devawbrentbk_settings_group',
            self::OPTION_KEY,
            [
                'type'              => 'array',
                'sanitize_callback' => [$this, 'sanitizeSettings'],
                'default'           => $this->defaultSettings(),
                'show_in_rest'      => false,
            ]
        );
    }

    /**
     * @param mixed $value
     * @return array<string, mixed>
     */
    public function sanitizeSettings(mixed $value): array
    {
        $value    = is_array($value) ? $value : [];
        $defaults = $this->defaultSettings();

        $billing_mode = isset($value['billing_mode']) ? sanitize_key((string) $value['billing_mode']) : $defaults['billing_mode'];
        if (! in_array($billing_mode, ['day', 'night'], true)) {
            $billing_mode = $defaults['billing_mode'];
        }

        $allowed_statuses = array_keys(wc_get_order_statuses());
        $blocked_statuses = isset($value['blocked_order_statuses']) && is_array($value['blocked_order_statuses'])
            ? array_values(array_intersect(array_map('sanitize_key', $value['blocked_order_statuses']), $allowed_statuses))
            : [];

        $fallback_singular = (string) $defaults['resource_label_singular'];
        $fallback_plural   = (string) $defaults['resource_label_plural'];

        $uninstall_behavior = isset($value['uninstall_behavior']) ? sanitize_key((string) $value['uninstall_behavior']) : $defaults['uninstall_behavior'];
        if (! in_array($uninstall_behavior, ['keep', 'delete_plugin_data'], true)) {
            $uninstall_behavior = $defaults['uninstall_behavior'];
        }

        $sanitized = [
            'billing_mode' => $billing_mode,
            'default_min_units' => max(1, $this->sanitizeAbsint($value['default_min_units'] ?? $defaults['default_min_units'], 1)),
            'blocked_order_statuses' => $blocked_statuses,
            'uninstall_behavior' => $uninstall_behavior,
            'show_remaining_availability' => ! empty($value['show_remaining_availability']) ? 'yes' : 'no',
            'show_quantity_selector' => ! empty($value['show_quantity_selector']) ? 'yes' : 'no',
            'resource_label_singular' => $this->sanitizeLabel($value['resource_label_singular'] ?? $defaults['resource_label_singular'], $fallback_singular),
            'resource_label_plural' => $this->sanitizeLabel($value['resource_label_plural'] ?? $defaults['resource_label_plural'], $fallback_plural),
        ];

        add_settings_error(
            self::OPTION_KEY,
            'settings_updated',
            __('Settings saved.', 'devagent-wbr-rentals-bookings'),
            'updated'
        );

        return $sanitized;
    }

    public function renderPage(string $page_id): void
    {
        switch ($page_id) {
            case 'devawbrentbk.settings.page':
                $this->renderSettingsPage();
                return;

            case 'devawbrentbk.logs.page':
                $this->renderLogsPage();
                return;

            case 'devawbrentbk.upgrade.page':
                $this->renderUpgradePage();
                return;

            case 'devawbrentbk.calendar.page':
                do_action('devawbrentbk_admin_render_page_calendar', $this->registry, $this);
                return;
        }

        echo '<div class="wrap"><h1>' . esc_html__('DevAgent WBR', 'devagent-wbr-rentals-bookings') . '</h1><p>' . esc_html__('This admin page is not available yet.', 'devagent-wbr-rentals-bookings') . '</p></div>';
    }

    private function renderSettingsPage(): void
    {
        if (! current_user_can((string) $this->surface_contract['capabilities']['actions']['manage_settings'])) {
            wp_die(esc_html__('You do not have permission to manage these settings.', 'devagent-wbr-rentals-bookings'));
        }

        $settings           = $this->getSettings();
        $statuses           = wc_get_order_statuses();
        $general_hook  = $this->registry->get('addon_hooks', 'devawbrentbk_addon_hooks_settings_after_general');
        $frontend_hook = $this->registry->get('addon_hooks', 'devawbrentbk_addon_hooks_settings_after_frontend');

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('DevAgent WBR Settings', 'devagent-wbr-rentals-bookings') . '</h1>';
        echo '<p>' . esc_html__('Configure the global booking behavior used as the starting point for Lite products and variations.', 'devagent-wbr-rentals-bookings') . '</p>';

        settings_errors(self::OPTION_KEY);

        echo '<h2 class="nav-tab-wrapper" id="devawbrentbk-settings-tabs">';
        echo '<a href="#devawbrentbk-settings-general" class="nav-tab nav-tab-active" data-devawbrentbk-settings-tab="general">' . esc_html__('General', 'devagent-wbr-rentals-bookings') . '</a>';
        echo '<a href="#devawbrentbk-settings-frontend" class="nav-tab" data-devawbrentbk-settings-tab="frontend">' . esc_html__('Frontend', 'devagent-wbr-rentals-bookings') . '</a>';
        echo '</h2>';

        echo '<form method="post" action="options.php">';
        settings_fields('devawbrentbk_settings_group');

        echo '<div id="devawbrentbk-settings-general" class="devawbrentbk-settings-panel is-active" data-devawbrentbk-settings-panel="general">';
        echo '<h2>' . esc_html__('Billing mode', 'devagent-wbr-rentals-bookings') . '</h2>';
        echo '<p>' . esc_html__('Choose how selected dates are interpreted across the site.', 'devagent-wbr-rentals-bookings') . '</p>';
        echo '<fieldset>';
        echo '<label style="display:block;margin-bottom:8px;">';
        echo '<input type="radio" name="' . esc_attr(self::OPTION_KEY) . '[billing_mode]" value="day"' . checked($settings['billing_mode'], 'day', false) . ' /> ';
        echo '<strong>' . esc_html__('Day', 'devagent-wbr-rentals-bookings') . '</strong> — ' . esc_html__('Allows a single date or an inclusive range. Example: 2026-05-10 to 2026-05-10 counts as 1 day.', 'devagent-wbr-rentals-bookings');
        echo '</label>';
        echo '<label style="display:block;">';
        echo '<input type="radio" name="' . esc_attr(self::OPTION_KEY) . '[billing_mode]" value="night"' . checked($settings['billing_mode'], 'night', false) . ' /> ';
        echo '<strong>' . esc_html__('Night', 'devagent-wbr-rentals-bookings') . '</strong> — ' . esc_html__('Requires check-in before check-out. Example: 2026-05-10 to 2026-05-11 counts as 1 night and the checkout day stays free.', 'devagent-wbr-rentals-bookings');
        echo '</label>';
        echo '</fieldset>';

        echo '<hr />';
        echo '<h2>' . esc_html__('Defaults', 'devagent-wbr-rentals-bookings') . '</h2>';
        echo '<p>' . esc_html__('These values are used as the default booking rules for products and variations.', 'devagent-wbr-rentals-bookings') . '</p>';
        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr>';
        echo '<th scope="row"><label for="devawbrentbk-default-min-units">' . esc_html__('Default minimum units', 'devagent-wbr-rentals-bookings') . '</label></th>';
        echo '<td><input id="devawbrentbk-default-min-units" name="' . esc_attr(self::OPTION_KEY) . '[default_min_units]" type="number" min="1" class="small-text" value="' . esc_attr((string) $settings['default_min_units']) . '" />';
        echo '<p class="description">' . esc_html__('Minimum number of days or nights required for a valid booking.', 'devagent-wbr-rentals-bookings') . '</p></td>';
        echo '</tr>';
        echo '</tbody></table>';

        echo '<hr />';
        echo '<h2>' . esc_html__('Blocked order statuses', 'devagent-wbr-rentals-bookings') . '</h2>';
        echo '<p>' . esc_html__('Select which WooCommerce order statuses should reduce availability. In Lite, completed is enabled by default so confirmed bookings remain blocked after fulfillment.', 'devagent-wbr-rentals-bookings') . '</p>';
        echo '<fieldset>';
        foreach ($statuses as $status_key => $status_label) {
            $checked = in_array($status_key, $settings['blocked_order_statuses'], true);
            echo '<label style="display:block;margin-bottom:6px;">';
            echo '<input type="checkbox" name="' . esc_attr(self::OPTION_KEY) . '[blocked_order_statuses][]" value="' . esc_attr($status_key) . '"' . checked($checked, true, false) . ' /> ';
            echo '<span>' . esc_html($status_label) . '</span>';
            if ($status_key === 'wc-processing') {
                echo ' <span class="description">' . esc_html__('Payment received and the order is actively being handled.', 'devagent-wbr-rentals-bookings') . '</span>';
            } elseif ($status_key === 'wc-on-hold') {
                echo ' <span class="description">' . esc_html__('The booking should stay blocked while payment or manual confirmation is pending.', 'devagent-wbr-rentals-bookings') . '</span>';
            } elseif ($status_key === 'wc-completed') {
                echo ' <span class="description">' . esc_html__('The booking remains blocked as a finished, confirmed reservation.', 'devagent-wbr-rentals-bookings') . '</span>';
            }
            echo '</label>';
        }
        echo '</fieldset>';

        echo '<hr />';
        echo '<h2>' . esc_html__('Uninstall behavior', 'devagent-wbr-rentals-bookings') . '</h2>';
        echo '<p>' . esc_html__('Choose what should happen when DevAgent WBR is deleted from the Plugins screen. This setting is not applied on deactivation.', 'devagent-wbr-rentals-bookings') . '</p>';
        echo '<fieldset>';
        echo '<label style="display:block;margin-bottom:8px;">';
        echo '<input type="radio" name="' . esc_attr(self::OPTION_KEY) . '[uninstall_behavior]" value="keep"' . checked($settings['uninstall_behavior'], 'keep', false) . ' /> ';
        echo '<strong>' . esc_html__('Do not delete plugin data', 'devagent-wbr-rentals-bookings') . '</strong> — ' . esc_html__('Recommended. Settings, product booking rules and calendar rules are kept if you reinstall the plugin later.', 'devagent-wbr-rentals-bookings');
        echo '</label>';
        echo '<label style="display:block;">';
        echo '<input type="radio" name="' . esc_attr(self::OPTION_KEY) . '[uninstall_behavior]" value="delete_plugin_data"' . checked($settings['uninstall_behavior'], 'delete_plugin_data', false) . ' /> ';
        echo '<strong>' . esc_html__('Delete DevAgent WBR plugin data', 'devagent-wbr-rentals-bookings') . '</strong> — ' . esc_html__('Removes DevAgent WBR settings, cache data and product-level booking rules. WooCommerce orders, sales data and order item booking details are preserved.', 'devagent-wbr-rentals-bookings');
        echo '</label>';
        echo '</fieldset>';

        if (is_array($general_hook)) {
            do_action('devawbrentbk_addon_hooks_settings_after_general', $settings, $this->registry);
        }

        echo '</div>';

        echo '<div id="devawbrentbk-settings-frontend" class="devawbrentbk-settings-panel" data-devawbrentbk-settings-panel="frontend" style="margin-top:32px;">';
        echo '<h2>' . esc_html__('Datepicker and frontend labels', 'devagent-wbr-rentals-bookings') . '</h2>';
        echo '<p>' . esc_html__('These labels prepare the Lite frontend to explain remaining availability clearly when capacity is greater than one.', 'devagent-wbr-rentals-bookings') . '</p>';
        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr>';
        echo '<th scope="row">' . esc_html__('Show remaining availability', 'devagent-wbr-rentals-bookings') . '</th>';
        echo '<td><label><input type="checkbox" name="' . esc_attr(self::OPTION_KEY) . '[show_remaining_availability]" value="yes"' . checked($settings['show_remaining_availability'], 'yes', false) . ' /> ' . esc_html__('Display the remaining quantity message on the frontend when it applies.', 'devagent-wbr-rentals-bookings') . '</label></td>';
        echo '</tr>';
        echo '<tr>';
        echo '<th scope="row">' . esc_html__('Show quantity selector', 'devagent-wbr-rentals-bookings') . '</th>';
        echo '<td><label><input type="checkbox" name="' . esc_attr(self::OPTION_KEY) . '[show_quantity_selector]" value="yes"' . checked($settings['show_quantity_selector'], 'yes', false) . ' /> ' . esc_html__('Allow customers to choose more than one item for booking products on the product page.', 'devagent-wbr-rentals-bookings') . '</label>';
        echo '<p class="description">' . esc_html__('When disabled, booking products are treated as one item per cart line.', 'devagent-wbr-rentals-bookings') . '</p></td>';
        echo '</tr>';
        echo '<tr>';
        echo '<th scope="row"><label for="devawbrentbk-resource-label-singular">' . esc_html__('Singular label', 'devagent-wbr-rentals-bookings') . '</label></th>';
        echo '<td><input id="devawbrentbk-resource-label-singular" name="' . esc_attr(self::OPTION_KEY) . '[resource_label_singular]" type="text" class="regular-text" value="' . esc_attr($settings['resource_label_singular']) . '" />';
        echo '<p class="description">' . esc_html__('Example: item, unit, bike, room.', 'devagent-wbr-rentals-bookings') . '</p></td>';
        echo '</tr>';
        echo '<tr>';
        echo '<th scope="row"><label for="devawbrentbk-resource-label-plural">' . esc_html__('Plural label', 'devagent-wbr-rentals-bookings') . '</label></th>';
        echo '<td><input id="devawbrentbk-resource-label-plural" name="' . esc_attr(self::OPTION_KEY) . '[resource_label_plural]" type="text" class="regular-text" value="' . esc_attr($settings['resource_label_plural']) . '" />';
        echo '<p class="description">' . esc_html__('Example: items, units, bikes, rooms.', 'devagent-wbr-rentals-bookings') . '</p></td>';
        echo '</tr>';
        echo '</tbody></table>';

        if (is_array($frontend_hook)) {
            do_action('devawbrentbk_addon_hooks_settings_after_frontend', $settings, $this->registry);
        }

        echo '</div>';
        submit_button(__('Save settings', 'devagent-wbr-rentals-bookings'));
        echo '</form>';
        echo '</div>';
    }

    private function renderLogsPage(): void
    {
        if (! current_user_can((string) $this->surface_contract['capabilities']['pages']['logs'])) {
            wp_die(esc_html__('You do not have permission to view this page.', 'devagent-wbr-rentals-bookings'));
        }

        $placeholder = $this->registry->get('premium_placeholders', 'devawbrentbk.premium.logs');
        $message     = is_array($placeholder) ? (string) ($placeholder['message'] ?? '') : '';

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Logs', 'devagent-wbr-rentals-bookings') . '</h1>';
        echo '<p>' . esc_html__('Logs are not functional in DevAgent WBR.', 'devagent-wbr-rentals-bookings') . '</p>';
        echo '<div class="notice notice-info inline"><p>' . esc_html($message !== '' ? $message : __('Logging is available in a premium extension.', 'devagent-wbr-rentals-bookings')) . '</p></div>';
        echo '<p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=devawbrentbk-upgrade')) . '">' . esc_html__('See upgrade options', 'devagent-wbr-rentals-bookings') . '</a></p>';
        echo '</div>';
    }

    private function renderUpgradePage(): void
    {
        if (! current_user_can((string) $this->surface_contract['capabilities']['pages']['upgrade'])) {
            wp_die(esc_html__('You do not have permission to view this page.', 'devagent-wbr-rentals-bookings'));
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Upgrade / Add-ons', 'devagent-wbr-rentals-bookings') . '</h1>';
        do_action('devawbrentbk_addon_hooks_upgrade_top', $this->registry);

        echo '<h2>' . esc_html__('Planned upgrade paths', 'devagent-wbr-rentals-bookings') . '</h2>';
        echo '<ul style="list-style:disc;padding-left:20px;">';
        echo '<li>' . esc_html__('Advanced availability management', 'devagent-wbr-rentals-bookings') . '</li>';
        echo '<li>' . esc_html__('Operational logs and diagnostics', 'devagent-wbr-rentals-bookings') . '</li>';
        echo '<li>' . esc_html__('Additional booking workflows and add-ons', 'devagent-wbr-rentals-bookings') . '</li>';
        echo '</ul>';

        do_action('devawbrentbk_addon_hooks_upgrade_bottom', $this->registry);

        echo '</div>';
    }

    /**
     * @return array<string, mixed>
     */
    private function getSettings(): array
    {
        $stored = get_option(self::OPTION_KEY, []);
        if (! is_array($stored)) {
            $stored = [];
        }

        return array_merge($this->defaultSettings(), $stored);
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultSettings(): array
    {
        return [
            'billing_mode' => 'day',
            'default_min_units' => 1,
            'blocked_order_statuses' => ['wc-completed'],
            'uninstall_behavior' => 'keep',
            'show_remaining_availability' => 'yes',
            'show_quantity_selector' => 'no',
            'resource_label_singular' => __('unit', 'devagent-wbr-rentals-bookings'),
            'resource_label_plural' => __('units', 'devagent-wbr-rentals-bookings'),
        ];
    }

    /**
     * @param array<string, mixed> $node
     */
    private function isNodeVisible(array $node): bool
    {
        return ! isset($node['visible']) || $node['visible'] !== false;
    }

    private function sanitizeAbsint(mixed $value, int $fallback): int
    {
        if (is_numeric($value)) {
            return absint((string) $value);
        }

        return $fallback;
    }

    private function sanitizeLabel(mixed $value, string $fallback): string
    {
        $label = sanitize_text_field((string) $value);
        return $label !== '' ? $label : $fallback;
    }
}

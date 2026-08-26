<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Admin;

use Devawbrentbk\RentalsBookings\Extensions\Extensions;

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
        $this->registry = $registry;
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
         * Allow extensions to contribute public admin nodes before menus,
         * settings pages and scoped assets are registered.
         */
        do_action('devawbrentbk_admin_register', $this->registry, $this->surface_contract);

        add_action('admin_menu', [$this, 'registerAdminMenu']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAdminAssets']);
    }

    /**
     * Execute registry asset callbacks only for their declared page, tab or
     * WordPress screen. Extensions may still use admin_enqueue_scripts directly.
     */
    public function enqueueAdminAssets(string $hook_suffix): void
    {
        unset($hook_suffix);

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen instanceof \WP_Screen) {
            return;
        }

        $page_slug = $this->requestedPageSlug();
        $page_id = $this->page_map[$page_slug] ?? '';
        $current_tab = $page_id === 'devawbrentbk.settings.page' ? $this->resolveCurrentSettingsTab(false) : null;
        $current_tab_id = is_array($current_tab) ? (string) ($current_tab['id'] ?? '') : '';

        $assets = $this->registry->allOfType('admin_assets');
        uasort($assets, static function (array $left, array $right): int {
            return ((int) ($left['priority'] ?? 10)) <=> ((int) ($right['priority'] ?? 10));
        });

        foreach ($assets as $asset) {
            if (! $this->isNodeRenderable($asset)) {
                continue;
            }

            $asset_page_id = (string) ($asset['page_id'] ?? '');
            if ($asset_page_id !== '' && $asset_page_id !== $page_id) {
                continue;
            }

            $asset_tab_id = (string) ($asset['tab_id'] ?? '');
            if ($asset_tab_id !== '' && $asset_tab_id !== $current_tab_id) {
                continue;
            }

            $screen_ids = isset($asset['screen_ids']) && is_array($asset['screen_ids']) ? $asset['screen_ids'] : [];
            if ($screen_ids !== [] && ! in_array($screen->id, $screen_ids, true)) {
                continue;
            }

            $callback = $asset['callback'] ?? null;
            if (! is_callable($callback)) {
                continue;
            }

            call_user_func($callback, $this->registry, $this, $asset, $screen);
        }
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
        $dedicated_default_submenus = [];

        foreach ($menus as $menu) {
            if (! $this->isNodeRenderable($menu)) {
                continue;
            }

            $default_page_id = (string) ($menu['default_page_id'] ?? '');
            $menu_slug = (string) ($menu['menu_slug'] ?? '');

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
                $menu_slug,
                function () use ($default_page_id): void {
                    $this->renderPage($default_page_id);
                }
            );
        }

        $submenus = $this->registry->allOfType('submenus');

        foreach ($submenus as $submenu) {
            if (! $this->isNodeRenderable($submenu)) {
                continue;
            }

            $parent_id = (string) ($submenu['parent'] ?? '');
            $parent = $this->registry->get('menus', $parent_id);
            if ($parent === null) {
                continue;
            }

            $parent_slug = (string) ($parent['menu_slug'] ?? '');
            $parent_default = (string) ($parent['default_page_id'] ?? '');
            $menu_slug = (string) ($submenu['menu_slug'] ?? '');
            $page_id = (string) ($submenu['page_id'] ?? '');

            if ($parent_slug === '' || $menu_slug === '' || $page_id === '' || $menu_slug === $parent_slug) {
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

            if ($page_id === $parent_default) {
                $dedicated_default_submenus[$parent_slug] = true;
            }
        }

        foreach (array_keys($dedicated_default_submenus) as $parent_slug) {
            remove_submenu_page($parent_slug, $parent_slug);
        }
    }

    public function registerSettings(): void
    {
        register_setting(
            'devawbrentbk_settings_group',
            self::OPTION_KEY,
            [
                'type' => 'array',
                'sanitize_callback' => [$this, 'sanitizeSettings'],
                'default' => $this->defaultSettings(),
                'show_in_rest' => false,
            ]
        );
    }

    /**
     * Preserve settings belonging to the other base tab when General and
     * Frontend are saved through separate forms.
     *
     * @param mixed $value
     * @return array<string, mixed>
     */
    public function sanitizeSettings(mixed $value): array
    {
        $value = is_array($value) ? $value : [];
        $defaults = $this->defaultSettings();
        $stored = get_option(self::OPTION_KEY, []);
        $stored = is_array($stored) ? $stored : [];
        $current = array_merge($defaults, $stored);
        $submitted_tab = sanitize_key((string) ($value['_submitted_tab'] ?? ''));
        $sanitize_all = ! in_array($submitted_tab, ['general', 'frontend'], true);
        $sanitized = $current;

        if ($submitted_tab === 'general' || $sanitize_all) {
            $billing_mode = isset($value['billing_mode']) ? sanitize_key((string) $value['billing_mode']) : (string) $current['billing_mode'];
            if (! in_array($billing_mode, ['day', 'night'], true)) {
                $billing_mode = (string) $defaults['billing_mode'];
            }

            $allowed_statuses = array_keys(wc_get_order_statuses());
            $blocked_statuses = isset($value['blocked_order_statuses']) && is_array($value['blocked_order_statuses'])
                ? array_values(array_intersect(array_map('sanitize_key', $value['blocked_order_statuses']), $allowed_statuses))
                : [];

            $uninstall_behavior = isset($value['uninstall_behavior'])
                ? sanitize_key((string) $value['uninstall_behavior'])
                : (string) $current['uninstall_behavior'];
            if (! in_array($uninstall_behavior, ['keep', 'delete_plugin_data'], true)) {
                $uninstall_behavior = (string) $defaults['uninstall_behavior'];
            }

            $sanitized['billing_mode'] = $billing_mode;
            $sanitized['default_min_units'] = max(1, $this->sanitizeAbsint($value['default_min_units'] ?? $current['default_min_units'], 1));
            $sanitized['blocked_order_statuses'] = $blocked_statuses;
            $sanitized['uninstall_behavior'] = $uninstall_behavior;
        }

        if ($submitted_tab === 'frontend' || $sanitize_all) {
            $fallback_singular = (string) $defaults['resource_label_singular'];
            $fallback_plural = (string) $defaults['resource_label_plural'];

            $sanitized['show_remaining_availability'] = ! empty($value['show_remaining_availability']) ? 'yes' : 'no';
            $sanitized['show_quantity_selector'] = ! empty($value['show_quantity_selector']) ? 'yes' : 'no';
            $sanitized['resource_label_singular'] = $this->sanitizeLabel($value['resource_label_singular'] ?? $current['resource_label_singular'], $fallback_singular);
            $sanitized['resource_label_plural'] = $this->sanitizeLabel($value['resource_label_plural'] ?? $current['resource_label_plural'], $fallback_plural);
        }

        add_settings_error(
            self::OPTION_KEY,
            'settings_updated',
            __('Settings saved.', 'devagent-wbr-rentals-bookings'),
            'updated'
        );

        return [
            'billing_mode' => (string) $sanitized['billing_mode'],
            'default_min_units' => max(1, absint($sanitized['default_min_units'])),
            'blocked_order_statuses' => is_array($sanitized['blocked_order_statuses']) ? $sanitized['blocked_order_statuses'] : [],
            'uninstall_behavior' => (string) $sanitized['uninstall_behavior'],
            'show_remaining_availability' => (string) $sanitized['show_remaining_availability'],
            'show_quantity_selector' => (string) $sanitized['show_quantity_selector'],
            'resource_label_singular' => (string) $sanitized['resource_label_singular'],
            'resource_label_plural' => (string) $sanitized['resource_label_plural'],
        ];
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
        $capability = (string) ($this->surface_contract['capabilities']['actions']['manage_settings'] ?? 'manage_woocommerce');
        if (! current_user_can($capability)) {
            wp_die(esc_html__('You do not have permission to manage these settings.', 'devagent-wbr-rentals-bookings'));
        }

        $tabs = $this->settingsTabs();
        if ($tabs === []) {
            wp_die(esc_html__('No settings tabs are available.', 'devagent-wbr-rentals-bookings'));
        }

        $current_tab = $this->resolveCurrentSettingsTab(true);
        if (! is_array($current_tab)) {
            $current_tab = reset($tabs);
        }

        echo '<div class="wrap devawbrentbk-settings-wrap">';
        echo '<h1>' . esc_html__('DevAgent WBR Settings', 'devagent-wbr-rentals-bookings') . '</h1>';
        echo '<p>' . esc_html__('Configure the global booking behavior and extension settings available for this installation.', 'devagent-wbr-rentals-bookings') . '</p>';

        settings_errors(self::OPTION_KEY);

        echo '<nav class="nav-tab-wrapper" id="devawbrentbk-settings-tabs" aria-label="' . esc_attr__('Settings tabs', 'devagent-wbr-rentals-bookings') . '">';
        foreach ($tabs as $tab) {
            $slug = (string) $tab['slug'];
            $active = $slug === (string) ($current_tab['slug'] ?? '');
            $url = add_query_arg(
                [
                    'page' => 'devawbrentbk-settings',
                    'tab' => $slug,
                ],
                admin_url('admin.php')
            );

            echo '<a href="' . esc_url($url) . '" class="nav-tab' . ($active ? ' nav-tab-active' : '') . '" data-devawbrentbk-settings-tab="' . esc_attr($slug) . '"' . ($active ? ' aria-current="page"' : '') . '>';
            echo esc_html((string) ($tab['label'] ?? $slug));
            echo '</a>';
        }
        echo '</nav>';

        echo '<div class="devawbrentbk-settings-panel is-active" data-devawbrentbk-settings-panel="' . esc_attr((string) ($current_tab['slug'] ?? '')) . '">';
        $this->renderSettingsTab($current_tab);
        echo '</div>';
        echo '</div>';
    }

    /**
     * @param array<string, mixed> $tab
     */
    private function renderSettingsTab(array $tab): void
    {
        $form = isset($tab['form']) && is_array($tab['form']) ? $tab['form'] : [];
        $form_enabled = ! empty($form['enabled']);
        $option_group = sanitize_key((string) ($form['option_group'] ?? ''));
        $slug = (string) ($tab['slug'] ?? '');

        if ($form_enabled && $option_group !== '') {
            echo '<form method="post" action="' . esc_url(admin_url('options.php')) . '">';
            settings_fields($option_group);

            if ($option_group === 'devawbrentbk_settings_group' && in_array($slug, ['general', 'frontend'], true)) {
                echo '<input type="hidden" name="' . esc_attr(self::OPTION_KEY) . '[_submitted_tab]" value="' . esc_attr($slug) . '" />';
            }
        }

        $render_mode = (string) ($tab['render_mode'] ?? 'blocks');

        if ($render_mode === 'core') {
            $this->renderCoreSettingsTab($slug, $tab);
        } elseif ($render_mode === 'callback') {
            $renderer = $tab['renderer'] ?? null;
            if (is_callable($renderer)) {
                call_user_func($renderer, $this->registry, $this, $tab);
            }
        } else {
            $this->renderBlocksForTab('devawbrentbk.settings.page', (string) ($tab['id'] ?? ''));
        }

        if ($render_mode !== 'blocks') {
            $this->renderRegisteredBlocks('devawbrentbk.settings.page', (string) ($tab['id'] ?? ''));
        }

        if ($form_enabled && $option_group !== '') {
            $submit_label = sanitize_text_field((string) ($form['submit_label'] ?? ''));
            submit_button($submit_label !== '' ? $submit_label : __('Save changes', 'devagent-wbr-rentals-bookings'));
            echo '</form>';
        }
    }

    /**
     * @param array<string, mixed> $tab
     */
    private function renderCoreSettingsTab(string $slug, array $tab): void
    {
        unset($tab);

        if ($slug === 'general') {
            $this->renderGeneralSettingsContent();
            return;
        }

        if ($slug === 'frontend') {
            $this->renderFrontendSettingsContent();
        }
    }

    private function renderGeneralSettingsContent(): void
    {
        $settings = $this->getSettings();
        $statuses = wc_get_order_statuses();
        $general_hook = $this->registry->get('addon_hooks', 'devawbrentbk_addon_hooks_settings_after_general');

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
        $this->renderRegisteredBlocks('devawbrentbk.settings.page', '', 'devawbrentbk.settings.general.section.billing_mode');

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
        $this->renderRegisteredBlocks('devawbrentbk.settings.page', '', 'devawbrentbk.settings.general.section.defaults');

        echo '<hr />';
        echo '<h2>' . esc_html__('Blocked order statuses', 'devagent-wbr-rentals-bookings') . '</h2>';
        echo '<p>' . esc_html__('Select which WooCommerce order statuses should reduce availability. Completed is enabled by default so confirmed bookings remain blocked after fulfillment.', 'devagent-wbr-rentals-bookings') . '</p>';
        echo '<fieldset>';
        foreach ($statuses as $status_key => $status_label) {
            $is_checked = in_array($status_key, $settings['blocked_order_statuses'], true);
            echo '<label style="display:block;margin-bottom:6px;">';
            echo '<input type="checkbox" name="' . esc_attr(self::OPTION_KEY) . '[blocked_order_statuses][]" value="' . esc_attr($status_key) . '"' . checked($is_checked, true, false) . ' /> ';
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
        $this->renderRegisteredBlocks('devawbrentbk.settings.page', '', 'devawbrentbk.settings.general.section.order_blocking');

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
    }

    private function renderFrontendSettingsContent(): void
    {
        $settings = $this->getSettings();
        $frontend_hook = $this->registry->get('addon_hooks', 'devawbrentbk_addon_hooks_settings_after_frontend');

        echo '<h2>' . esc_html__('Datepicker and frontend labels', 'devagent-wbr-rentals-bookings') . '</h2>';
        echo '<p>' . esc_html__('Configure availability messages and quantity selection on booking product pages.', 'devagent-wbr-rentals-bookings') . '</p>';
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

        $this->renderRegisteredBlocks('devawbrentbk.settings.page', '', 'devawbrentbk.settings.frontend.section.datepicker');
        $this->renderRegisteredBlocks('devawbrentbk.settings.page', '', 'devawbrentbk.settings.frontend.section.remaining_availability');

        if (is_array($frontend_hook)) {
            do_action('devawbrentbk_addon_hooks_settings_after_frontend', $settings, $this->registry);
        }
    }

    /**
     * Execute valid renderable block callbacks for an exact page, tab or section.
     */
    public function renderRegisteredBlocks(string $page_id, string $tab_id = '', string $section_id = ''): void
    {
        $blocks = $this->registry->allOfType('renderable_blocks');
        uasort($blocks, static function (array $left, array $right): int {
            return ((int) ($left['priority'] ?? 10)) <=> ((int) ($right['priority'] ?? 10));
        });

        foreach ($blocks as $block) {
            if (! $this->isNodeRenderable($block)) {
                continue;
            }

            $block_page_id = (string) ($block['page_id'] ?? '');
            $block_tab_id = (string) ($block['tab_id'] ?? '');
            $block_section_id = (string) ($block['section_id'] ?? '');

            if ($section_id !== '') {
                if ($block_section_id !== $section_id) {
                    continue;
                }
            } elseif ($tab_id !== '') {
                if ($block_tab_id !== $tab_id || $block_section_id !== '') {
                    continue;
                }
            } elseif ($block_page_id !== $page_id || $block_tab_id !== '' || $block_section_id !== '') {
                continue;
            }

            if ($block_page_id !== '' && $block_page_id !== $page_id) {
                continue;
            }

            $renderer = $block['renderer'] ?? null;
            if (! is_callable($renderer)) {
                continue;
            }

            call_user_func($renderer, $this->registry, $this, $block);
        }
    }

    /**
     * Execute all blocks assigned directly to a tab or to one of its sections.
     */
    public function renderBlocksForTab(string $page_id, string $tab_id): void
    {
        $blocks = $this->registry->allOfType('renderable_blocks');
        uasort($blocks, static function (array $left, array $right): int {
            return ((int) ($left['priority'] ?? 10)) <=> ((int) ($right['priority'] ?? 10));
        });

        foreach ($blocks as $block) {
            if (! $this->isNodeRenderable($block)) {
                continue;
            }

            $block_page_id = (string) ($block['page_id'] ?? '');
            if ($block_page_id !== '' && $block_page_id !== $page_id) {
                continue;
            }

            $belongs_to_tab = (string) ($block['tab_id'] ?? '') === $tab_id;
            $section_id = (string) ($block['section_id'] ?? '');

            if (! $belongs_to_tab && $section_id !== '') {
                $section = $this->registry->get('sections', $section_id);
                $belongs_to_tab = is_array($section) && (string) ($section['tab_id'] ?? '') === $tab_id;
            }

            if (! $belongs_to_tab) {
                continue;
            }

            $renderer = $block['renderer'] ?? null;
            if (! is_callable($renderer)) {
                continue;
            }

            call_user_func($renderer, $this->registry, $this, $block);
        }
    }

    private function renderLogsPage(): void
    {
        if (! current_user_can((string) ($this->surface_contract['capabilities']['pages']['logs'] ?? 'manage_woocommerce'))) {
            wp_die(esc_html__('You do not have permission to view this page.', 'devagent-wbr-rentals-bookings'));
        }

        $placeholder = $this->registry->get('premium_placeholders', 'devawbrentbk.premium.logs');
        $message = is_array($placeholder) ? (string) ($placeholder['message'] ?? '') : '';

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Logs', 'devagent-wbr-rentals-bookings') . '</h1>';
        echo '<p>' . esc_html__('Logs are not functional in DevAgent WBR.', 'devagent-wbr-rentals-bookings') . '</p>';
        echo '<div class="notice notice-info inline"><p>' . esc_html($message !== '' ? $message : __('Logging is available in a premium extension.', 'devagent-wbr-rentals-bookings')) . '</p></div>';
        echo '<p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=devawbrentbk-upgrade')) . '">' . esc_html__('See upgrade options', 'devagent-wbr-rentals-bookings') . '</a></p>';
        echo '</div>';
    }

    private function renderUpgradePage(): void
    {
        if (! current_user_can((string) ($this->surface_contract['capabilities']['pages']['upgrade'] ?? 'manage_woocommerce'))) {
            wp_die(esc_html__('You do not have permission to view this page.', 'devagent-wbr-rentals-bookings'));
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Upgrade / Add-ons', 'devagent-wbr-rentals-bookings') . '</h1>';
        do_action('devawbrentbk_addon_hooks_upgrade_top', $this->registry);

        echo '<h2>' . esc_html__('Installed add-ons', 'devagent-wbr-rentals-bookings') . '</h2>';
        $extensions = Extensions::all();

        if ($extensions === []) {
            echo '<p>' . esc_html__('No DevAgent WBR add-ons have declared an extension manifest.', 'devagent-wbr-rentals-bookings') . '</p>';
        } else {
            echo '<div class="devawbrentbk-installed-addons">';
            foreach ($extensions as $extension) {
                $this->renderExtensionCard($extension);
            }
            echo '</div>';
        }

        $this->renderRegisteredBlocks('devawbrentbk.upgrade.page');

        $available_addons = $this->availableAddonsForExtensions($extensions);

        echo '<div class="devawbrentbk-available-addons-section">';
        echo '<h2>' . esc_html__('Available add-ons', 'devagent-wbr-rentals-bookings') . '</h2>';
        echo '<p class="description">' . esc_html__('Extend DevAgent WBR with optional add-ons designed for specific rental and booking needs.', 'devagent-wbr-rentals-bookings') . '</p>';
        echo '<div class="devawbrentbk-available-addons">';
        foreach ($available_addons as $addon) {
            $this->renderAvailableAddonCard($addon);
        }
        echo '</div>';
        echo '</div>';

        do_action('devawbrentbk_addon_hooks_upgrade_bottom', $this->registry);
        echo '</div>';
    }

    /**
     * Hide commercial cards whose stable slug is already declared by an
     * extension manifest. Add-ons without an active manifest remain visible.
     *
     * @param array<int, array<string, mixed>> $extensions
     * @return array<int, array<string, string>>
     */
    private function availableAddonsForExtensions(array $extensions): array
    {
        $declared_extension_slugs = [];

        foreach ($extensions as $extension) {
            $extension_slug = sanitize_title((string) ($extension['slug'] ?? ''));
            if ($extension_slug !== '') {
                $declared_extension_slugs[$extension_slug] = true;
            }
        }

        return array_values(
            array_filter(
                $this->availableAddons(),
                static function (array $addon) use ($declared_extension_slugs): bool {
                    $addon_slug = sanitize_title((string) ($addon['slug'] ?? ''));

                    return $addon_slug === '' || ! isset($declared_extension_slugs[$addon_slug]);
                }
            )
        );
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function availableAddons(): array
    {
        return [
            [
                'slug' => 'devagent-wbr-dynamic-pricing',
                'name' => __('DevAgent WBR — Dynamic Pricing', 'devagent-wbr-rentals-bookings'),
                'badge' => __('Premium add-on', 'devagent-wbr-rentals-bookings'),
                'description' => __('Add seasonal pricing to your rentals and bookings so the same product can use different rates during selected date periods.', 'devagent-wbr-rentals-bookings'),
                'license' => __('Annual license', 'devagent-wbr-rentals-bookings'),
                'cta' => __('View add-on and buy license', 'devagent-wbr-rentals-bookings'),
                'url' => 'https://devagent.es/devagent-wbr-dynamic-pricing',
            ],
            [
                'slug' => 'devagent-wbr-hourly-appointments',
                'name' => __('DevAgent WBR — Hourly Bookings & Appointments', 'devagent-wbr-rentals-bookings'),
                'badge' => __('PREMIUM ADD-ON', 'devagent-wbr-rentals-bookings'),
                'description' => __('Accept hourly bookings and appointments with configurable schedules, time slots, duration and capacity for simple and variable booking products.', 'devagent-wbr-rentals-bookings'),
                'license' => __('Annual license', 'devagent-wbr-rentals-bookings'),
                'cta' => __('View add-on and buy license', 'devagent-wbr-rentals-bookings'),
                'url' => 'https://devagent.es/devagent-wbr-hourly-appointments/',
                'icon_url' => DEVAWBRENTBK_PLUGIN_URL . 'assets/images/admin/devawbrentbk-hourly-appointments.svg',
            ],
        ];
    }

    /**
     * @param array<string, string> $addon
     */
    private function renderAvailableAddonCard(array $addon): void
    {
        $name = (string) ($addon['name'] ?? '');
        $url = (string) ($addon['url'] ?? '');

        if ($name === '' || $url === '') {
            return;
        }

        /* translators: %s: add-on name. */
        $aria_label = sprintf(__('Learn more about %s', 'devagent-wbr-rentals-bookings'), $name);

        echo '<a class="devawbrentbk-available-addon-card" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr($aria_label) . '">';

        $icon_url = (string) ($addon['icon_url'] ?? '');
        if ($icon_url !== '') {
            echo '<span class="devawbrentbk-available-addon-card__icon devawbrentbk-available-addon-card__icon--image" aria-hidden="true"><img src="' . esc_url($icon_url) . '" alt="" /></span>';
        } else {
            echo '<span class="devawbrentbk-available-addon-card__icon dashicons dashicons-chart-line" aria-hidden="true"></span>';
        }

        echo '<span class="devawbrentbk-available-addon-card__content">';

        $badge = (string) ($addon['badge'] ?? '');
        if ($badge !== '') {
            echo '<span class="devawbrentbk-available-addon-card__badge">' . esc_html($badge) . '</span>';
        }

        echo '<span class="devawbrentbk-available-addon-card__title">' . esc_html($name) . '</span>';

        $description = (string) ($addon['description'] ?? '');
        if ($description !== '') {
            echo '<span class="devawbrentbk-available-addon-card__description">' . esc_html($description) . '</span>';
        }

        echo '<span class="devawbrentbk-available-addon-card__footer">';

        $license = (string) ($addon['license'] ?? '');
        if ($license !== '') {
            echo '<span class="devawbrentbk-available-addon-card__license">' . esc_html($license) . '</span>';
        }

        $cta = (string) ($addon['cta'] ?? '');
        if ($cta !== '') {
            echo '<span class="devawbrentbk-available-addon-card__cta">' . esc_html($cta) . '<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></span>';
        }

        echo '</span>';
        echo '</span>';
        echo '</a>';
    }

    /**
     * @param array<string, mixed> $extension
     */
    private function renderExtensionCard(array $extension): void
    {
        $status = (string) ($extension['status'] ?? 'active');
        $status_labels = [
            'active' => __('Active', 'devagent-wbr-rentals-bookings'),
            'inactive' => __('Inactive', 'devagent-wbr-rentals-bookings'),
            'incompatible' => __('Incompatible', 'devagent-wbr-rentals-bookings'),
            'error' => __('Error', 'devagent-wbr-rentals-bookings'),
        ];

        echo '<div class="card">';
        echo '<h3>' . esc_html((string) ($extension['name'] ?? '')) . '</h3>';
        echo '<p><strong>' . esc_html__('Version:', 'devagent-wbr-rentals-bookings') . '</strong> ' . esc_html((string) ($extension['version'] ?? '')) . '</p>';
        echo '<p><strong>' . esc_html__('Status:', 'devagent-wbr-rentals-bookings') . '</strong> ' . esc_html((string) ($status_labels[$status] ?? $status)) . '</p>';

        $requires_base = (string) ($extension['requires_base'] ?? '');
        if ($requires_base !== '') {
            echo '<p><strong>' . esc_html__('Requires DevAgent WBR:', 'devagent-wbr-rentals-bookings') . '</strong> ' . esc_html($requires_base) . '</p>';
        }

        $description = (string) ($extension['description'] ?? '');
        if ($description !== '') {
            echo '<p>' . esc_html($description) . '</p>';
        }

        $manage_url = (string) ($extension['manage_url'] ?? '');
        $documentation_url = (string) ($extension['documentation_url'] ?? '');
        $support_url = (string) ($extension['support_url'] ?? '');

        if ($manage_url !== '' || $documentation_url !== '' || $support_url !== '') {
            echo '<p>';
            if ($manage_url !== '') {
                echo '<a class="button button-primary" href="' . esc_url($manage_url) . '">' . esc_html__('Manage', 'devagent-wbr-rentals-bookings') . '</a> ';
            }
            if ($documentation_url !== '') {
                echo '<a class="button" href="' . esc_url($documentation_url) . '">' . esc_html__('Documentation', 'devagent-wbr-rentals-bookings') . '</a> ';
            }
            if ($support_url !== '') {
                echo '<a class="button" href="' . esc_url($support_url) . '">' . esc_html__('Support', 'devagent-wbr-rentals-bookings') . '</a>';
            }
            echo '</p>';
        }

        echo '</div>';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function settingsTabs(): array
    {
        $tabs = [];

        foreach ($this->registry->allOfType('tabs') as $tab) {
            if ((string) ($tab['page_id'] ?? '') !== 'devawbrentbk.settings.page') {
                continue;
            }

            $tab['slug'] = $this->tabSlug($tab);
            if ($tab['slug'] === '' || ! $this->isTabAvailable($tab)) {
                continue;
            }

            $tabs[] = $tab;
        }

        usort($tabs, static function (array $left, array $right): int {
            $priority = ((int) ($left['priority'] ?? 10)) <=> ((int) ($right['priority'] ?? 10));
            if ($priority !== 0) {
                return $priority;
            }

            return strcmp((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
        });

        return $tabs;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveCurrentSettingsTab(bool $enforce_direct_access): ?array
    {
        $tabs = $this->settingsTabs();
        if ($tabs === []) {
            return null;
        }

        $requested_slug = $this->requestedTabSlug();
        if ($requested_slug === '') {
            $requested_slug = 'general';
        }

        foreach ($tabs as $tab) {
            if ((string) ($tab['slug'] ?? '') === $requested_slug) {
                return $tab;
            }
        }

        if ($enforce_direct_access && $this->registeredSettingsTabBySlug($requested_slug) !== null) {
            wp_die(esc_html__('You do not have permission to open this settings tab.', 'devagent-wbr-rentals-bookings'));
        }

        foreach ($tabs as $tab) {
            if ((string) ($tab['slug'] ?? '') === 'general') {
                return $tab;
            }
        }

        return reset($tabs) ?: null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function registeredSettingsTabBySlug(string $slug): ?array
    {
        foreach ($this->registry->allOfType('tabs') as $tab) {
            if ((string) ($tab['page_id'] ?? '') !== 'devawbrentbk.settings.page') {
                continue;
            }

            if ($this->tabSlug($tab) === $slug) {
                return $tab;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $tab
     */
    private function isTabAvailable(array $tab): bool
    {
        if (isset($tab['enabled']) && $tab['enabled'] === false) {
            return false;
        }

        $visible = ! isset($tab['visible']) || $tab['visible'] !== false;
        if (! $visible && ! empty($tab['auto_visible_when_contributed'])) {
            $visible = $this->tabHasContributions($tab);
        }

        if (! $visible) {
            return false;
        }

        $capability = sanitize_key((string) ($tab['capability'] ?? 'manage_woocommerce'));
        return $capability === '' || current_user_can($capability);
    }

    /**
     * @param array<string, mixed> $tab
     */
    private function tabHasContributions(array $tab): bool
    {
        if (($tab['render_mode'] ?? '') === 'callback' && is_callable($tab['renderer'] ?? null)) {
            return true;
        }

        $tab_id = (string) ($tab['id'] ?? '');
        foreach ($this->registry->allOfType('renderable_blocks') as $block) {
            if (! $this->isNodeRenderable($block) || ! is_callable($block['renderer'] ?? null)) {
                continue;
            }

            if ((string) ($block['tab_id'] ?? '') === $tab_id) {
                return true;
            }

            $section_id = (string) ($block['section_id'] ?? '');
            if ($section_id !== '') {
                $section = $this->registry->get('sections', $section_id);
                if (is_array($section) && (string) ($section['tab_id'] ?? '') === $tab_id) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $tab
     */
    private function tabSlug(array $tab): string
    {
        $slug = sanitize_key((string) ($tab['slug'] ?? ''));
        if ($slug !== '') {
            return $slug;
        }

        $id = (string) ($tab['id'] ?? '');
        $parts = explode('.', $id);
        return sanitize_key((string) end($parts));
    }

    /**
     * @param array<string, mixed> $node
     */
    private function isNodeRenderable(array $node): bool
    {
        if (isset($node['visible']) && $node['visible'] === false) {
            return false;
        }

        if (isset($node['enabled']) && $node['enabled'] === false) {
            return false;
        }

        $capability = sanitize_key((string) ($node['capability'] ?? ''));
        return $capability === '' || current_user_can($capability);
    }

    private function requestedPageSlug(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing parameter.
        return isset($_GET['page']) ? sanitize_key((string) wp_unslash($_GET['page'])) : '';
    }

    private function requestedTabSlug(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing parameter.
        return isset($_GET['tab']) ? sanitize_key((string) wp_unslash($_GET['tab'])) : '';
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

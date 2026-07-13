<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings;

use Devawbrentbk\RentalsBookings\Support\Compatibility;

if (! defined('ABSPATH')) {
    exit;
}

final class PluginBootstrap
{
    private static bool $booted = false;

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        self::$booted = true;

        register_activation_hook(
            DEVAWBRENTBK_PLUGIN_FILE,
            [self::class, 'onActivation']
        );

        add_action('admin_notices', [self::class, 'renderCompatibilityNotice'], 1);
        add_action('init', [self::class, 'load'], 0);
    }

    public static function onActivation(): void
    {
        $errors = Compatibility::errors(false);

        if ($errors === []) {
            return;
        }

        wp_die(
            '<p><strong>' . esc_html('DevAgent WBR cannot be activated because the environment does not meet the minimum requirements.') . '</strong></p>'
            . '<ul><li>' . implode('</li><li>', array_map('esc_html', $errors)) . '</li></ul>',
            esc_html('Plugin activation failed'),
            ['back_link' => true]
        );
    }

    public static function load(): void
    {
        if (Compatibility::errors() !== []) {
            return;
        }

        Plugin::instance()->init();
    }

    public static function renderCompatibilityNotice(): void
    {
        if (! current_user_can('activate_plugins')) {
            return;
        }

        $errors = Compatibility::errors();
        if ($errors === []) {
            return;
        }

        echo '<div class="notice notice-error"><p><strong>'
            . esc_html__('DevAgent WBR detected compatibility issues.', 'devagent-wbr-rentals-bookings')
            . '</strong></p><ul>';

        foreach ($errors as $error) {
            echo '<li>' . esc_html($error) . '</li>';
        }

        echo '</ul></div>';
    }
}

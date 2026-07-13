<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Support;

if (! defined('ABSPATH')) {
    exit;
}

final class Compatibility
{
    /**
     * @return string[]
     */
    public static function errors(bool $translate = true): array
    {
        $errors = [];

        if (version_compare(PHP_VERSION, DEVAWBRENTBK_REQUIRED_PHP, '<')) {
            $errors[] = sprintf(
                /* translators: 1: required PHP version, 2: current PHP version */
                /* translators: 1: required PHP version, 2: current PHP version. */
                self::message('DevAgent WBR requires PHP %1$s or newer. Current version: %2$s.', $translate),
                DEVAWBRENTBK_REQUIRED_PHP,
                PHP_VERSION
            );
        }

        $wp_version = get_bloginfo('version');
        if ($wp_version && version_compare($wp_version, DEVAWBRENTBK_REQUIRED_WP, '<')) {
            $errors[] = sprintf(
                /* translators: 1: required WordPress version, 2: current WordPress version */
                /* translators: 1: required WordPress version, 2: current WordPress version. */
                self::message('DevAgent WBR requires WordPress %1$s or newer. Current version: %2$s.', $translate),
                DEVAWBRENTBK_REQUIRED_WP,
                $wp_version
            );
        }

        $wc_version = null;
        if (defined('WC_VERSION')) {
            $wc_version = WC_VERSION;
        } elseif (class_exists('WooCommerce') && method_exists('WooCommerce', 'instance')) {
            try {
                $instance = \WooCommerce::instance();
                if (isset($instance->version)) {
                    $wc_version = (string) $instance->version;
                }
            } catch (\Throwable $throwable) {
                $wc_version = null;
            }
        }

        if ($wc_version === null) {
            $errors[] = sprintf(
                /* translators: 1: required WooCommerce version. */
                self::message('DevAgent WBR requires WooCommerce %1$s or newer to be installed and active.', $translate),
                DEVAWBRENTBK_REQUIRED_WC
            );
        } elseif (version_compare($wc_version, DEVAWBRENTBK_REQUIRED_WC, '<')) {
            $errors[] = sprintf(
                /* translators: 1: required WooCommerce version, 2: current WooCommerce version */
                /* translators: 1: required WooCommerce version, 2: current WooCommerce version. */
                self::message('DevAgent WBR requires WooCommerce %1$s or newer. Current version: %2$s.', $translate),
                DEVAWBRENTBK_REQUIRED_WC,
                $wc_version
            );
        }

        return $errors;
    }

    private static function message(string $message, bool $translate): string
    {
        if (! $translate || did_action('init') === 0) {
            return $message;
        }

        switch ($message) {
            case 'DevAgent WBR requires PHP %1$s or newer. Current version: %2$s.':
                /* translators: 1: required PHP version, 2: current PHP version. */
                return __('DevAgent WBR requires PHP %1$s or newer. Current version: %2$s.', 'devagent-wbr-rentals-bookings');

            case 'DevAgent WBR requires WordPress %1$s or newer. Current version: %2$s.':
                /* translators: 1: required WordPress version, 2: current WordPress version. */
                return __('DevAgent WBR requires WordPress %1$s or newer. Current version: %2$s.', 'devagent-wbr-rentals-bookings');

            case 'DevAgent WBR requires WooCommerce %1$s or newer to be installed and active.':
                /* translators: 1: required WooCommerce version. */
                return __('DevAgent WBR requires WooCommerce %1$s or newer to be installed and active.', 'devagent-wbr-rentals-bookings');

            case 'DevAgent WBR requires WooCommerce %1$s or newer. Current version: %2$s.':
                /* translators: 1: required WooCommerce version, 2: current WooCommerce version. */
                return __('DevAgent WBR requires WooCommerce %1$s or newer. Current version: %2$s.', 'devagent-wbr-rentals-bookings');
        }

        return $message;
    }

}

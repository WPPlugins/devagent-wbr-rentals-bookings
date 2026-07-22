<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Extensions;

if (! defined('ABSPATH')) {
    exit;
}

final class Extensions
{
    /**
     * Return normalized manifests registered through devawbrentbk_extensions.
     * Invalid or incomplete manifests are ignored to keep the base plugin safe.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        $extensions = apply_filters('devawbrentbk_extensions', []);

        if (! is_array($extensions)) {
            return [];
        }

        $normalized = [];

        foreach ($extensions as $extension) {
            if (! is_array($extension)) {
                continue;
            }

            $manifest = self::normalize($extension);
            if ($manifest === null) {
                continue;
            }

            $normalized[$manifest['id']] = $manifest;
        }

        return array_values($normalized);
    }

    /**
     * @param array<string, mixed> $extension
     * @return array<string, mixed>|null
     */
    private static function normalize(array $extension): ?array
    {
        $id = sanitize_key((string) ($extension['id'] ?? ''));
        $slug = sanitize_title((string) ($extension['slug'] ?? ''));
        $name = sanitize_text_field((string) ($extension['name'] ?? ''));
        $version = self::sanitizeVersion($extension['version'] ?? '');

        if ($id === '' || $slug === '' || $name === '' || $version === '') {
            return null;
        }

        $requires_base = self::sanitizeVersion($extension['requires_base'] ?? '');
        $status = sanitize_key((string) ($extension['status'] ?? 'active'));
        if (! in_array($status, ['active', 'inactive', 'incompatible', 'error'], true)) {
            $status = 'active';
        }

        if ($requires_base !== '' && defined('DEVAWBRENTBK_VERSION') && version_compare(DEVAWBRENTBK_VERSION, $requires_base, '<')) {
            $status = 'incompatible';
        }

        $plugin_file = sanitize_text_field((string) ($extension['plugin_file'] ?? ''));
        if ($plugin_file !== '' && (str_contains($plugin_file, '..') || str_contains($plugin_file, '://'))) {
            $plugin_file = '';
        }

        return [
            'id' => $id,
            'slug' => $slug,
            'name' => $name,
            'version' => $version,
            'plugin_file' => $plugin_file,
            'requires_base' => $requires_base,
            'description' => sanitize_text_field((string) ($extension['description'] ?? '')),
            'status' => $status,
            'manage_url' => esc_url_raw((string) ($extension['manage_url'] ?? '')),
            'documentation_url' => esc_url_raw((string) ($extension['documentation_url'] ?? '')),
            'support_url' => esc_url_raw((string) ($extension['support_url'] ?? '')),
        ];
    }

    private static function sanitizeVersion(mixed $version): string
    {
        $version = sanitize_text_field((string) $version);

        if ($version === '' || preg_match('/^[0-9A-Za-z.+_-]+$/', $version) !== 1) {
            return '';
        }

        return $version;
    }
}

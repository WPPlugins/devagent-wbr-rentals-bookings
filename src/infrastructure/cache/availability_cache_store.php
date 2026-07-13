<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Infrastructure\Cache;

if (! defined('ABSPATH')) {
    exit;
}

final class AvailabilityCacheStore
{
    /**
     * @param array<string, mixed> $settings
     */
    public function buildKey(int $productId, int $variationId, string $billingMode, string $rangeStart, string $rangeEnd, array $settings): string
    {
        $payload = [
            'product_id' => $productId,
            'variation_id' => $variationId,
            'billing_mode' => $billingMode,
            'range_start' => $rangeStart,
            'range_end' => $rangeEnd,
            'version' => $settings['version'] ?? '',
            'product_cache_buster' => $this->versionToken($productId, 0),
            'variation_cache_buster' => $variationId > 0 ? $this->versionToken($productId, $variationId) : '',
        ];

        return 'availability_' . md5(wp_json_encode($payload) ?: '');
    }

    public function get(string $key): mixed
    {
        return get_transient($this->transientName($key));
    }

    public function set(string $key, mixed $value, int $ttl = 300): void
    {
        set_transient($this->transientName($key), $value, $ttl);
    }

    public function invalidateForProduct(int $productId, int $variationId = 0): void
    {
        $this->bumpVersion($productId, 0);

        if ($variationId > 0) {
            $this->bumpVersion($productId, $variationId);
        }
    }

    public function invalidateAll(): void
    {
        update_option('devawbrentbk_availability_cache_global_version', (string) microtime(true), false);
    }

    private function transientName(string $key): string
    {
        $globalVersion = (string) get_option('devawbrentbk_availability_cache_global_version', '1');
        return 'devawbrentbk_' . md5($globalVersion . '|' . $key);
    }

    private function versionToken(int $productId, int $variationId): string
    {
        $suffix = $variationId > 0 ? $productId . '_' . $variationId : (string) $productId;
        return (string) get_option('devawbrentbk_availability_cache_version_' . $suffix, '1');
    }

    private function bumpVersion(int $productId, int $variationId): void
    {
        $suffix = $variationId > 0 ? $productId . '_' . $variationId : (string) $productId;
        update_option('devawbrentbk_availability_cache_version_' . $suffix, (string) microtime(true), false);
    }
}

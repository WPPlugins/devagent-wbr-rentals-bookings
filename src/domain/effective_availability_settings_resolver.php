<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Domain;

if (! defined('ABSPATH')) {
    exit;
}

final class EffectiveAvailabilitySettingsResolver
{
    /**
     * Backward-compatible alias for older frontend code paths.
     *
     * @return array<string, mixed>
     */
    public function resolveForProduct(int $productId, int $variationId = 0): array
    {
        return $this->resolve($productId, $variationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function resolve(int $productId, int $variationId = 0): array
    {
        $siteSettings = (array) get_option('devawbrentbk_settings', []);
        $targetId = $variationId > 0 ? $variationId : $productId;

        $billingMode = $this->normalizeBillingMode($this->siteString($siteSettings, 'billing_mode', 'day'));
        $defaultMinUnits = $this->siteInt($siteSettings, 'default_min_units', 1, 1);

        $capacityPerDay = $this->metaIntWithInheritance($productId, $variationId, '_devawbrentbk_capacity_per_day', 1, 1);
        $minUnits = $this->metaIntWithInheritance($productId, $variationId, '_devawbrentbk_min_units', $defaultMinUnits, 1);

        $parentBlackouts = BlackoutIndex::fromRaw(get_post_meta($productId, '_devawbrentbk_blackouts', true));
        $variationBlackouts = $variationId > 0
            ? BlackoutIndex::fromRaw(get_post_meta($variationId, '_devawbrentbk_blackouts', true))
            : BlackoutIndex::fromRaw([]);

        $blackouts = BlackoutIndex::merge($parentBlackouts, $variationBlackouts);
        $effectiveCapacity = max(1, $capacityPerDay);

        return [
            'product_id' => $productId,
            'variation_id' => $variationId,
            'target_id' => $targetId,
            'billing_mode' => $billingMode,
            'capacity_per_day' => $capacityPerDay,
            'effective_capacity_per_day' => $effectiveCapacity,
            'min_units' => $minUnits,
            'blackouts' => $blackouts,
            'version' => $this->buildVersion($productId, $variationId, $siteSettings),
        ];
    }

    private function siteString(array $settings, string $key, string $fallback): string
    {
        $value = isset($settings[$key]) ? sanitize_text_field((string) $settings[$key]) : '';
        return $value !== '' ? $value : $fallback;
    }

    private function siteInt(array $settings, string $key, int $fallback, int $minimum): int
    {
        if (! isset($settings[$key]) || $settings[$key] === '') {
            return $fallback;
        }

        return max($minimum, absint($settings[$key]));
    }

    private function metaIntWithInheritance(int $productId, int $variationId, string $metaKey, int $fallback, int $minimum): int
    {
        $variationRaw = $variationId > 0 ? get_post_meta($variationId, $metaKey, true) : '';
        if ($variationId > 0 && $variationRaw !== '') {
            return max($minimum, absint($variationRaw));
        }

        $productRaw = get_post_meta($productId, $metaKey, true);
        if ($productRaw !== '') {
            return max($minimum, absint($productRaw));
        }

        return $fallback;
    }

    private function normalizeBillingMode(string $billingMode): string
    {
        return in_array($billingMode, ['day', 'night'], true) ? $billingMode : 'day';
    }

    private function buildVersion(int $productId, int $variationId, array $siteSettings): string
    {
        $payload = [
            'site_settings' => [
                'billing_mode' => $this->normalizeBillingMode((string) ($siteSettings['billing_mode'] ?? 'day')),
                'default_min_units' => $siteSettings['default_min_units'] ?? 1,
                'blocked_order_statuses' => $siteSettings['blocked_order_statuses'] ?? [],
            ],
            'product_meta' => [
                '_devawbrentbk_capacity_per_day' => get_post_meta($productId, '_devawbrentbk_capacity_per_day', true),
                '_devawbrentbk_min_units' => get_post_meta($productId, '_devawbrentbk_min_units', true),
                '_devawbrentbk_blackouts' => BlackoutIndex::fromRaw(get_post_meta($productId, '_devawbrentbk_blackouts', true))->all(),
            ],
            'variation_meta' => $variationId > 0 ? [
                '_devawbrentbk_capacity_per_day' => get_post_meta($variationId, '_devawbrentbk_capacity_per_day', true),
                '_devawbrentbk_min_units' => get_post_meta($variationId, '_devawbrentbk_min_units', true),
                '_devawbrentbk_blackouts' => BlackoutIndex::fromRaw(get_post_meta($variationId, '_devawbrentbk_blackouts', true))->all(),
            ] : [],
        ];

        return md5(wp_json_encode($payload) ?: '');
    }
}

<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Infrastructure\Cache;

if (! defined('ABSPATH')) {
    exit;
}

final class AvailabilityCacheInvalidator
{
    public function __construct(private AvailabilityCacheStore $cacheStore)
    {
    }

    public function init(): void
    {
        add_action('updated_option', [$this, 'onUpdatedOption'], 10, 3);
        add_action('added_post_meta', [$this, 'onMetaChanged'], 10, 4);
        add_action('updated_post_meta', [$this, 'onMetaChanged'], 10, 4);
        add_action('deleted_post_meta', [$this, 'onMetaChanged'], 10, 4);
        add_action('woocommerce_order_status_changed', [$this, 'onOrderStatusChanged'], 10, 4);
        add_action('woocommerce_new_order_item', [$this, 'onOrderItemChanged'], 10, 3);
        add_action('woocommerce_before_delete_order_item', [$this, 'onBeforeDeleteOrderItem'], 10, 1);
        add_action('woocommerce_saved_order_items', [$this, 'onOrderItemsSaved'], 10, 2);
        add_action('save_post_product', [$this, 'onProductSaved'], 10, 3);
        add_action('save_post_product_variation', [$this, 'onProductSaved'], 10, 3);
    }

    public function onUpdatedOption(string $option, mixed $oldValue, mixed $value): void
    {
        if ($option !== 'devawbrentbk_settings') {
            return;
        }

        $this->cacheStore->invalidateAll();
    }

    public function onMetaChanged(mixed $metaId, mixed $objectId, mixed $metaKey, mixed $metaValue): void
    {
        $normalizedMetaKey = is_string($metaKey) ? $metaKey : '';
        if ($normalizedMetaKey === '' || ! str_starts_with($normalizedMetaKey, '_devawbrentbk_')) {
            return;
        }

        $normalizedObjectId = $this->normalizeObjectId($objectId, $metaId);
        if ($normalizedObjectId <= 0) {
            return;
        }

        $postType = get_post_type($normalizedObjectId);
        if (! in_array($postType, ['product', 'product_variation'], true)) {
            return;
        }

        if ($postType === 'product_variation') {
            $parentId = (int) wp_get_post_parent_id($normalizedObjectId);
            if ($parentId > 0) {
                $this->cacheStore->invalidateForProduct($parentId, $normalizedObjectId);
            }
            return;
        }

        $this->cacheStore->invalidateForProduct($normalizedObjectId);
    }

    public function onOrderStatusChanged(int $orderId, string $from, string $to, \WC_Order $order): void
    {
        $blocked = $this->blockedStatuses();
        $fromKey = str_starts_with($from, 'wc-') ? $from : 'wc-' . $from;
        $toKey = str_starts_with($to, 'wc-') ? $to : 'wc-' . $to;

        if (! in_array($fromKey, $blocked, true) && ! in_array($toKey, $blocked, true)) {
            return;
        }

        $this->invalidateFromOrder($order);
    }

    public function onOrderItemChanged(int $itemId, \WC_Order_Item $item, int $orderId): void
    {
        if (! $item instanceof \WC_Order_Item_Product) {
            return;
        }

        $this->invalidateFromOrderItem($item);
    }

    public function onBeforeDeleteOrderItem(int $itemId): void
    {
        $item = WC_Order_Factory::get_order_item($itemId);
        if (! $item instanceof \WC_Order_Item_Product) {
            return;
        }

        $this->invalidateFromOrderItem($item);
    }

    /**
     * @param array<string, mixed> $items
     */
    public function onOrderItemsSaved(int $orderId, array $items): void
    {
        $order = wc_get_order($orderId);
        if (! $order instanceof \WC_Order) {
            return;
        }

        $this->invalidateFromOrder($order);
    }

    public function onProductSaved(int $postId, \WP_Post $post, bool $update): void
    {
        if ($post->post_type === 'product_variation') {
            $parentId = (int) wp_get_post_parent_id($postId);
            if ($parentId > 0) {
                $this->cacheStore->invalidateForProduct($parentId, $postId);
            }
            return;
        }

        $this->cacheStore->invalidateForProduct($postId);
    }

    private function invalidateFromOrder(\WC_Order $order): void
    {
        foreach ($order->get_items('line_item') as $item) {
            if (! $item instanceof \WC_Order_Item_Product) {
                continue;
            }

            $this->invalidateFromOrderItem($item);
        }
    }

    private function invalidateFromOrderItem(\WC_Order_Item_Product $item): void
    {
        $productId = (int) $item->get_product_id();
        $variationId = (int) $item->get_variation_id();

        if ($productId <= 0) {
            return;
        }

        $this->cacheStore->invalidateForProduct($productId, $variationId);
    }

    private function normalizeObjectId(mixed $objectId, mixed $metaId): int
    {
        if (is_scalar($objectId) && absint($objectId) > 0) {
            return absint($objectId);
        }

        if (is_array($metaId)) {
            foreach ($metaId as $candidateMetaId) {
                if (! is_scalar($candidateMetaId)) {
                    continue;
                }

                $meta = get_metadata_by_mid('post', absint($candidateMetaId));
                if ($meta instanceof \stdClass && isset($meta->post_id)) {
                    return absint($meta->post_id);
                }
            }
        }

        if (is_scalar($metaId) && absint($metaId) > 0) {
            $meta = get_metadata_by_mid('post', absint($metaId));
            if ($meta instanceof \stdClass && isset($meta->post_id)) {
                return absint($meta->post_id);
            }
        }

        return 0;
    }

    /**
     * @return string[]
     */
    private function blockedStatuses(): array
    {
        $settings = (array) get_option('devawbrentbk_settings', []);
        $selected = isset($settings['blocked_order_statuses']) && is_array($settings['blocked_order_statuses'])
            ? array_values(array_filter(array_map('sanitize_text_field', $settings['blocked_order_statuses'])))
            : [];

        $default = ['wc-processing', 'wc-on-hold', 'wc-completed'];
        $statuses = $selected !== [] ? $selected : $default;
        $statuses = apply_filters('devawbrentbk_blocked_order_statuses', $statuses);

        if (! is_array($statuses) || $statuses === []) {
            return $default;
        }

        return array_values(array_unique(array_filter(array_map(
            static function (string $status): string {
                $status = sanitize_text_field($status);
                if ($status === '') {
                    return '';
                }

                return str_starts_with($status, 'wc-') ? $status : 'wc-' . $status;
            },
            $statuses
        ))));
    }
}

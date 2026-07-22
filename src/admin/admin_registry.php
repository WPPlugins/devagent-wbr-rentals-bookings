<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Admin;

if (! defined('ABSPATH')) {
    exit;
}

final class AdminRegistry
{
    /**
     * @var array<string, array<string, array<string, mixed>>>
     */
    private array $nodes = [
        'menus' => [],
        'submenus' => [],
        'tabs' => [],
        'sections' => [],
        'settings_groups' => [],
        'fields' => [],
        'commands' => [],
        'renderable_blocks' => [],
        'admin_assets' => [],
        'premium_placeholders' => [],
        'addon_hooks' => [],
    ];

    public function add(string $type, string $id, array $definition): void
    {
        $this->assertTypeExists($type);
        $id = $this->normalizeRequiredIdentifier($id, 'Admin registry node ID');
        $this->nodes[$type][$id] = $this->normalizeNode($type, $id, $definition);
    }

    public function remove(string $type, string $id): void
    {
        $this->assertTypeExists($type);
        $id = $this->normalizeRequiredIdentifier($id, 'Admin registry node ID');
        unset($this->nodes[$type][$id]);
    }

    public function replace(string $type, string $id, array $definition): void
    {
        $this->assertTypeExists($type);
        $id = $this->normalizeRequiredIdentifier($id, 'Admin registry node ID');

        if (! isset($this->nodes[$type][$id])) {
            throw new \InvalidArgumentException(sprintf('Admin node "%s" of type "%s" is not registered.', esc_html($id), esc_html($type)));
        }

        $this->nodes[$type][$id] = $this->normalizeNode($type, $id, $definition);
    }

    public function reorder(string $type, array $ordered_ids): void
    {
        $this->assertTypeExists($type);

        $reordered = [];
        foreach ($ordered_ids as $id) {
            if (! is_string($id) || ! $this->isValidIdentifier($id)) {
                continue;
            }

            if (isset($this->nodes[$type][$id])) {
                $reordered[$id] = $this->nodes[$type][$id];
            }
        }

        foreach ($this->nodes[$type] as $id => $definition) {
            if (! isset($reordered[$id])) {
                $reordered[$id] = $definition;
            }
        }

        $this->nodes[$type] = $reordered;
    }

    public function hide(string $type, string $id): void
    {
        $this->setVisibility($type, $id, false);
    }

    public function show(string $type, string $id): void
    {
        $this->setVisibility($type, $id, true);
    }

    public function disablePlaceholder(string $id): void
    {
        $id = $this->normalizeRequiredIdentifier($id, 'Premium placeholder ID');

        if (! isset($this->nodes['premium_placeholders'][$id])) {
            throw new \InvalidArgumentException(sprintf('Premium placeholder "%s" is not registered.', esc_html($id)));
        }

        $this->nodes['premium_placeholders'][$id]['enabled'] = false;
    }

    public function get(string $type, string $id): ?array
    {
        $this->assertTypeExists($type);

        if (! $this->isValidIdentifier($id)) {
            return null;
        }

        return $this->nodes[$type][$id] ?? null;
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function all(): array
    {
        return $this->nodes;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function allOfType(string $type): array
    {
        $this->assertTypeExists($type);
        return $this->nodes[$type];
    }

    private function assertTypeExists(string $type): void
    {
        if (! array_key_exists($type, $this->nodes)) {
            throw new \InvalidArgumentException(sprintf('Unknown admin registry node type "%s".', esc_html($type)));
        }
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    private function normalizeNode(string $type, string $id, array $definition): array
    {
        $definition['id'] = $id;
        $definition['visible'] = $this->normalizeBoolean($definition['visible'] ?? true, true);
        $definition['enabled'] = $this->normalizeBoolean($definition['enabled'] ?? true, true);

        if (array_key_exists('priority', $definition)) {
            $definition['priority'] = (int) $definition['priority'];
        }

        if (array_key_exists('capability', $definition)) {
            $definition['capability'] = sanitize_key((string) $definition['capability']);
        }

        foreach (['page_id', 'tab_id', 'section_id', 'parent', 'settings_group'] as $identifier_key) {
            if (array_key_exists($identifier_key, $definition)) {
                $definition[$identifier_key] = $this->normalizeOptionalIdentifier($definition[$identifier_key]);
            }
        }

        foreach (['menu_slug', 'slug', 'option_group'] as $slug_key) {
            if (array_key_exists($slug_key, $definition)) {
                $definition[$slug_key] = sanitize_key((string) $definition[$slug_key]);
            }
        }

        if ($type === 'tabs') {
            $render_mode = sanitize_key((string) ($definition['render_mode'] ?? 'blocks'));
            $definition['render_mode'] = in_array($render_mode, ['core', 'callback', 'blocks'], true)
                ? $render_mode
                : 'blocks';

            $form = isset($definition['form']) && is_array($definition['form']) ? $definition['form'] : [];
            $definition['form'] = [
                'enabled' => $this->normalizeBoolean($form['enabled'] ?? false, false),
                'option_group' => sanitize_key((string) ($form['option_group'] ?? '')),
                'submit_label' => sanitize_text_field((string) ($form['submit_label'] ?? '')),
            ];
        }

        if (array_key_exists('renderer', $definition) && ! is_callable($definition['renderer'])) {
            $definition['renderer'] = null;
        }

        if (array_key_exists('callback', $definition) && ! is_callable($definition['callback'])) {
            $definition['callback'] = null;
        }

        if (array_key_exists('screen_ids', $definition)) {
            $screen_ids = is_array($definition['screen_ids']) ? $definition['screen_ids'] : [];
            $definition['screen_ids'] = array_values(array_filter(array_map(
                static fn (mixed $screen_id): string => sanitize_key((string) $screen_id),
                $screen_ids
            )));
        }

        return $definition;
    }

    private function setVisibility(string $type, string $id, bool $visible): void
    {
        $this->assertTypeExists($type);
        $id = $this->normalizeRequiredIdentifier($id, 'Admin registry node ID');

        if (! isset($this->nodes[$type][$id])) {
            throw new \InvalidArgumentException(sprintf('Admin node "%s" of type "%s" is not registered.', esc_html($id), esc_html($type)));
        }

        $this->nodes[$type][$id]['visible'] = $visible;
    }

    private function normalizeRequiredIdentifier(string $value, string $label): string
    {
        $value = trim($value);

        if (! $this->isValidIdentifier($value)) {
            throw new \InvalidArgumentException(sprintf('%s "%s" is invalid.', esc_html($label), esc_html($value)));
        }

        return $value;
    }

    private function normalizeOptionalIdentifier(mixed $value): string
    {
        $value = trim(sanitize_text_field((string) $value));
        return $this->isValidIdentifier($value) ? $value : '';
    }

    private function isValidIdentifier(string $value): bool
    {
        return $value !== '' && preg_match('/^[A-Za-z0-9._-]+$/', $value) === 1;
    }

    private function normalizeBoolean(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (bool) $value;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }

            if (in_array($normalized, ['0', 'false', 'no', 'off', ''], true)) {
                return false;
            }
        }

        return $default;
    }
}

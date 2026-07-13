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
        $this->nodes[$type][$id] = $this->normalizeNode($id, $definition);
    }

    public function remove(string $type, string $id): void
    {
        $this->assertTypeExists($type);
        unset($this->nodes[$type][$id]);
    }

    public function replace(string $type, string $id, array $definition): void
    {
        $this->assertTypeExists($type);
        if (! isset($this->nodes[$type][$id])) {
            throw new \InvalidArgumentException(sprintf('Admin node "%s" of type "%s" is not registered.', esc_html($id), esc_html($type)));
        }

        $this->nodes[$type][$id] = $this->normalizeNode($id, $definition);
    }

    public function reorder(string $type, array $ordered_ids): void
    {
        $this->assertTypeExists($type);

        $reordered = [];
        foreach ($ordered_ids as $id) {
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
        if (! isset($this->nodes['premium_placeholders'][$id])) {
            throw new \InvalidArgumentException(sprintf('Premium placeholder "%s" is not registered.', esc_html($id)));
        }

        $this->nodes['premium_placeholders'][$id]['enabled'] = false;
    }

    public function get(string $type, string $id): ?array
    {
        $this->assertTypeExists($type);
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
    private function normalizeNode(string $id, array $definition): array
    {
        if (! isset($definition['id'])) {
            $definition['id'] = $id;
        }

        if (! array_key_exists('visible', $definition)) {
            $definition['visible'] = true;
        }

        if (! array_key_exists('enabled', $definition)) {
            $definition['enabled'] = true;
        }

        return $definition;
    }

    private function setVisibility(string $type, string $id, bool $visible): void
    {
        $this->assertTypeExists($type);

        if (! isset($this->nodes[$type][$id])) {
            throw new \InvalidArgumentException(sprintf('Admin node "%s" of type "%s" is not registered.', esc_html($id), esc_html($type)));
        }

        $this->nodes[$type][$id]['visible'] = $visible;
    }
}

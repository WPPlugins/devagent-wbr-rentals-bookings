<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Kernel;

if (! defined('ABSPATH')) {
    exit;
}

final class ServiceContainer
{
    /**
     * @var array<string, mixed>
     */
    private array $entries = [];

    /**
     * @var array<string, mixed>
     */
    private array $resolved = [];

    public function set(string $id, mixed $entry): void
    {
        $this->entries[$id] = $entry;
        unset($this->resolved[$id]);
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->entries) || array_key_exists($id, $this->resolved);
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->resolved)) {
            return $this->resolved[$id];
        }

        if (! array_key_exists($id, $this->entries)) {
            throw new \InvalidArgumentException(sprintf('Service "%s" is not registered.', esc_html($id)));
        }

        $entry = $this->entries[$id];
        if ($entry instanceof \Closure) {
            $value = $entry($this);
            $this->resolved[$id] = $value;
            return $value;
        }

        return $entry;
    }

    public function remove(string $id): void
    {
        unset($this->entries[$id], $this->resolved[$id]);
    }
}

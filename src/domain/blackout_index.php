<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Domain;

if (! defined('ABSPATH')) {
    exit;
}

final class BlackoutIndex
{
    /**
     * @var array<string, array{date:string, blocked:bool, capacity_override:int|null}>
     */
    private array $entries;

    /**
     * @param array<string, array{date:string, blocked:bool, capacity_override:int|null}> $entries
     */
    private function __construct(array $entries)
    {
        $this->entries = $entries;
    }

    public static function fromRaw(mixed $rawValue): self
    {
        if (! is_array($rawValue)) {
            return new self([]);
        }

        $entries = [];
        foreach ($rawValue as $row) {
            if (! is_array($row)) {
                continue;
            }

            $date = isset($row['date']) ? sanitize_text_field((string) $row['date']) : '';
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                continue;
            }

            $type = isset($row['type']) ? sanitize_key((string) $row['type']) : '';
            $hasCanonicalCapacityOverride = array_key_exists('capacity_override', $row)
                && $row['capacity_override'] !== ''
                && $row['capacity_override'] !== null;
            $hasLegacyCapacityOverride = $type === 'capacity_override'
                && array_key_exists('capacity', $row)
                && $row['capacity'] !== ''
                && $row['capacity'] !== null;

            $capacityOverride = null;
            if ($hasCanonicalCapacityOverride) {
                $capacityOverride = max(0, absint($row['capacity_override']));
            } elseif ($hasLegacyCapacityOverride) {
                $capacityOverride = max(0, absint($row['capacity']));
            }

            $blocked = false;
            if (array_key_exists('blocked', $row)) {
                $blocked = ! empty($row['blocked']);
            } elseif ($type === 'block') {
                $blocked = true;
            }

            $entries[$date] = [
                'date' => $date,
                'blocked' => $blocked,
                'capacity_override' => $capacityOverride,
            ];
        }

        ksort($entries);

        return new self($entries);
    }

    public static function merge(self $parentIndex, self $variationIndex): self
    {
        $entries = $parentIndex->entries;

        foreach ($variationIndex->entries as $date => $entry) {
            $entries[$date] = $entry;
        }

        ksort($entries);

        return new self($entries);
    }

    public function isBlocked(string $date): bool
    {
        return isset($this->entries[$date]) ? (bool) $this->entries[$date]['blocked'] : false;
    }

    public function capacityOverride(string $date): ?int
    {
        return $this->entries[$date]['capacity_override'] ?? null;
    }

    /**
     * @return array<string, array{date:string, blocked:bool, capacity_override:int|null}>
     */
    public function all(): array
    {
        return $this->entries;
    }
}

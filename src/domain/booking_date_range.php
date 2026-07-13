<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Domain;

use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use DateTimeZone;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingDateRange
{
    private DateTimeImmutable $start;

    private DateTimeImmutable $end;

    private string $billingMode;

    private function __construct(DateTimeImmutable $start, DateTimeImmutable $end, string $billingMode)
    {
        $this->start = $start;
        $this->end = $end;
        $this->billingMode = $billingMode;
    }

    public static function fromStrings(string $startDate, string $endDate, string $billingMode): self
    {
        $timezone = wp_timezone();
        $start = self::parseDate($startDate, $timezone);
        $end = self::parseDate($endDate, $timezone);
        $billingMode = self::normalizeBillingMode($billingMode);

        if ($billingMode === 'night' && $start >= $end) {
            throw new \InvalidArgumentException('Night bookings require start date before end date.');
        }

        if ($billingMode === 'day' && $start > $end) {
            throw new \InvalidArgumentException('Day bookings require start date before or equal to end date.');
        }

        return new self($start, $end, $billingMode);
    }

    public function startDate(): string
    {
        return $this->start->format('Y-m-d');
    }

    public function endDate(): string
    {
        return $this->end->format('Y-m-d');
    }

    public function billingMode(): string
    {
        return $this->billingMode;
    }

    public function units(): int
    {
        $diff = (int) $this->start->diff($this->end)->days;

        return $this->billingMode === 'day' ? $diff + 1 : $diff;
    }

    /**
     * @return string[]
     */
    public function selectionDates(): array
    {
        return self::datesBetween($this->start, $this->end);
    }

    /**
     * @return string[]
     */
    public function occupiedDates(): array
    {
        $lastOccupied = $this->lastOccupiedDate();

        if ($lastOccupied < $this->start) {
            return [];
        }

        return self::datesBetween($this->start, $lastOccupied);
    }

    /**
     * @return string[]
     */
    public function bufferedDates(int $bufferBefore, int $bufferAfter): array
    {
        $dates = [];
        $firstOccupied = $this->start;
        $lastOccupied = $this->lastOccupiedDate();

        for ($index = 1; $index <= max(0, $bufferBefore); $index++) {
            $dates[] = $firstOccupied->sub(new DateInterval('P' . $index . 'D'))->format('Y-m-d');
        }

        for ($index = 1; $index <= max(0, $bufferAfter); $index++) {
            $dates[] = $lastOccupied->add(new DateInterval('P' . $index . 'D'))->format('Y-m-d');
        }

        return array_values(array_unique($dates));
    }

    /**
     * @return string[]
     */
    public function affectedDates(int $bufferBefore, int $bufferAfter): array
    {
        return array_values(array_unique(array_merge(
            $this->occupiedDates(),
            $this->bufferedDates($bufferBefore, $bufferAfter)
        )));
    }

    public function includesDate(string $date): bool
    {
        return in_array($date, $this->selectionDates(), true);
    }

    public function occupiesDate(string $date): bool
    {
        return in_array($date, $this->occupiedDates(), true);
    }

    /**
     * @return string[]
     */
    public static function datesBetween(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        if ($end < $start) {
            return [];
        }

        $period = new DatePeriod($start, new DateInterval('P1D'), $end->add(new DateInterval('P1D')));
        $dates = [];

        foreach ($period as $date) {
            $dates[] = $date->format('Y-m-d');
        }

        return $dates;
    }

    private function lastOccupiedDate(): DateTimeImmutable
    {
        return $this->billingMode === 'night'
            ? $this->end->sub(new DateInterval('P1D'))
            : $this->end;
    }

    private static function parseDate(string $value, DateTimeZone $timezone): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        if (! $date instanceof DateTimeImmutable || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Invalid booking date format.');
        }

        return $date;
    }

    private static function normalizeBillingMode(string $billingMode): string
    {
        $billingMode = strtolower(trim($billingMode));
        if (! in_array($billingMode, ['day', 'night'], true)) {
            return 'day';
        }

        return $billingMode;
    }
}

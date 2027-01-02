<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Service;

final class EventFilter
{
    /**
     * Only an explicit zero clears the configured station. A preset can be excluded from the dropdown.
     * Without a dropdown nobody can choose "all", so a zero from an old reset link keeps the preset.
     */
    public static function station(iterable $stations, ?string $requested, int $preset, bool $selectable = true): int
    {
        if ($requested === '0') {
            return $selectable ? 0 : $preset;
        }
        if ($requested === null || !preg_match('/^[1-9][0-9]*$/D', $requested)) {
            return $preset;
        }
        foreach ($stations as $station) {
            if ((string)$station->getUid() === $requested) {
                return (int)$requested;
            }
        }
        return $preset;
    }

    /** A submitted 0 explicitly selects all years, even after a fixed preset, if the year can be chosen. */
    public static function selectedYear(int|string $preset, ?string $requested, bool $selectable = true): int
    {
        if ($requested === '0' && $selectable) {
            return 0;
        }
        if ($requested !== null && preg_match('/^[1-9][0-9]{3}$/D', $requested)) {
            return (int)$requested;
        }
        $year = (string)$preset;
        if ($year === 'current') {
            return (int)date('Y');
        }
        return preg_match('/^[1-9][0-9]{3}$/D', $year) ? (int)$year : 0;
    }

    /** Configured archive boundaries cannot be widened by a submitted form. */
    public static function period(mixed $from, mixed $to, int $year, ?string $inputFrom, ?string $inputTo, ?array $search): array
    {
        $lower = self::date($from)?->format('Y-m-d');
        $upper = self::date($to)?->format('Y-m-d');
        $start = self::inputDate($inputFrom);
        $end = self::inputDate($inputTo);
        if (!$start && !$end && $year > 0) {
            $start = sprintf('%04d-01-01', $year);
            $end = sprintf('%04d-12-31', $year);
        }
        $starts = array_filter([$lower, $start, $search['from'] ?? null]);
        $ends = array_filter([$upper, $end, $search['to'] ?? null]);
        return [$starts ? max($starts) : null, $ends ? min($ends) : null];
    }

    private static function inputDate(?string $value): ?string
    {
        return $value && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
            && self::searchDate($value) !== null ? $value : null;
    }

    /**
     * Recognizes a date entered as the complete search term.
     *
     * @return array{from: string, to: string}|null
     */
    public static function searchDate(string $searchTerm): ?array
    {
        if (str_contains($searchTerm, "\0")) {
            return null;
        }
        $searchTerm = trim($searchTerm);
        $date = null;

        if (preg_match('/^\d{4}$/', $searchTerm)) {
            return ['from' => $searchTerm . '-01-01', 'to' => $searchTerm . '-12-31'];
        }

        foreach (['!Y-m-d', '!d.m.Y', '!d/m/Y'] as $format) {
            $candidate = \DateTime::createFromFormat($format, $searchTerm);
            $errors = \DateTime::getLastErrors();
            if ($candidate instanceof \DateTime && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                $date = $candidate;
                break;
            }
        }

        if (!$date instanceof \DateTime) {
            return null;
        }

        $formattedDate = $date->format('Y-m-d');
        return ['from' => $formattedDate, 'to' => $formattedDate];
    }

    public static function date($value): ?\DateTime
    {
        if ($value instanceof \DateTime) {
            return clone $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return new \DateTime($value->format('Y-m-d H:i:s'));
        }

        if ($value === null || $value === '' || $value === '0') {
            return null;
        }

        if (is_numeric($value)) {
            return (new \DateTime())->setTimestamp((int)$value);
        }

        if (is_string($value) && strtotime($value) !== false) {
            return new \DateTime($value);
        }

        return null;
    }
}

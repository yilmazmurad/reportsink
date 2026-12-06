<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Internal;

/**
 * Lenient, typed accessors for decoded JSON objects. Browsers are inconsistent about types
 * (numbers as strings, empty strings instead of null), so every accessor normalises.
 *
 * @internal
 */
final class Fields
{
    /**
     * First non-empty string (numbers are converted) among the given keys.
     *
     * @param array<mixed> $data
     */
    public static function string(array $data, string ...$keys): ?string
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;
            if (\is_string($value) && '' !== $value) {
                return $value;
            }
            if (\is_int($value) || \is_float($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * First integral value among the given keys.
     *
     * @param array<mixed> $data
     */
    public static function int(array $data, string ...$keys): ?int
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;
            if (\is_int($value)) {
                return $value;
            }
            if (\is_float($value) && is_finite($value) && $value >= -9.0e15 && $value <= 9.0e15) {
                return (int) round($value);
            }
            if (\is_string($value) && 1 === preg_match('/^-?\d{1,15}$/', $value)) {
                return (int) $value;
            }
        }

        return null;
    }

    /**
     * First numeric value among the given keys.
     *
     * @param array<mixed> $data
     */
    public static function float(array $data, string ...$keys): ?float
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;
            if (\is_int($value) || \is_float($value)) {
                return (float) $value;
            }
            if (\is_string($value) && is_numeric($value)) {
                return (float) $value;
            }
        }

        return null;
    }

    /**
     * Parses a date given either as milliseconds since the epoch or as a date string.
     */
    public static function date(mixed $value): ?\DateTimeImmutable
    {
        $utc = new \DateTimeZone('UTC');
        if (\is_int($value) || \is_float($value)) {
            if (!is_finite((float) $value) || $value < 0) {
                return null;
            }
            $date = \DateTimeImmutable::createFromFormat('U.u', \sprintf('%.6F', $value / 1000), $utc);

            return false === $date ? null : $date->setTimezone($utc);
        }
        if (\is_string($value) && '' !== $value) {
            try {
                return (new \DateTimeImmutable($value, $utc))->setTimezone($utc);
            } catch (\Exception) {
                return null;
            }
        }

        return null;
    }
}

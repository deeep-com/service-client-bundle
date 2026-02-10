<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

final class ConfigHelper
{
    /**
     * @param array<string, mixed> $data
     */
    public static function extractInt(array $data, string $key, int $default): int
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function extractFloat(array $data, string $key, float $default): float
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (float) $value : $default;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function extractBool(array $data, string $key, bool $default): bool
    {
        $value = $data[$key] ?? null;

        if ($value === null) {
            return $default;
        }

        return (bool) $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function extractString(array $data, string $key, string $default): string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * @template T
     * @param array<string, mixed> $data
     * @param list<T> $default
     * @return list<T>
     */
    public static function extractArray(array $data, string $key, array $default): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? array_values($value) : $default;
    }

    /**
     * @param array<mixed> $values
     * @return array<int>
     */
    public static function toIntArray(array $values): array
    {
        $filtered = array_values(array_filter($values, 'is_numeric'));

        return array_map(static fn (string|int|float $v): int => (int) $v, $filtered);
    }

    /**
     * @param array<mixed> $values
     * @return array<string>
     */
    public static function toStringArray(array $values): array
    {
        return array_values(array_filter($values, 'is_string'));
    }
}

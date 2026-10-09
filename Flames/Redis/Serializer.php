<?php
declare(strict_types=1);


namespace Flames\Redis;

/**
 * Value encoding for Redis SET/GET-style commands.
 * Prefers igbinary when the extension is loaded, falls back to PHP serialize().
 *
 * @internal
 */
final class Serializer
{
    private const string IGBINARY_PREFIX = "\x00\x00\x00\x01";
    private const string PHP_PREFIX      = "\x00\x00\x00\x02";

    public static function usesIgbinary(): bool
    {
        return function_exists('igbinary_serialize');
    }

    public static function shouldEncode(mixed $value): bool
    {
        return is_array($value) || is_object($value);
    }

    public static function encode(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (!self::shouldEncode($value)) {
            if (is_bool($value)) {
                return $value ? '1' : '0';
            }

            return (string) $value;
        }

        if (self::usesIgbinary()) {
            return self::IGBINARY_PREFIX . igbinary_serialize($value);
        }

        return self::PHP_PREFIX . serialize($value);
    }

    public static function decode(?string $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (str_starts_with($value, self::IGBINARY_PREFIX)) {
            $payload = substr($value, strlen(self::IGBINARY_PREFIX));
            if (function_exists('igbinary_unserialize')) {
                return igbinary_unserialize($payload);
            }
        }

        if (str_starts_with($value, self::PHP_PREFIX)) {
            return unserialize(substr($value, strlen(self::PHP_PREFIX)));
        }

        return $value;
    }

    /** @return list<string> */
    public static function decodeList(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $out = [];
        foreach ($values as $value) {
            $out[] = self::decode($value);
        }
        return $out;
    }

    /** @return array<string, mixed>|null */
    public static function decodeMap(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $out = [];
        $key = null;
        foreach ($values as $i => $value) {
            if ($i % 2 === 0) {
                $key = (string) $value;
                continue;
            }
            if ($key !== null) {
                $out[$key] = self::decode($value);
            }
        }
        return $out;
    }
}

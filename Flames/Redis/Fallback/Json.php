<?php
declare(strict_types=1);


namespace Flames\Redis\Fallback;

/**
 * RedisJSON fallbacks using plain string keys (SET/GET + json_encode/decode).
 *
 * @internal
 */
final class Json
{
    private const string NATIVE_FAILED = '__flames_native_failed__';

    /** @param list<mixed> $arguments */
    public static function set(object $redis, array $arguments, callable $native): mixed
    {
        $nativeResult = self::tryNative($native, 'JSON.SET');
        if ($nativeResult !== self::NATIVE_FAILED) {
            return self::normalizeSetResult($nativeResult);
        }

        $key   = (string) ($arguments[0] ?? '');
        $path  = (string) ($arguments[1] ?? '$');
        $value = $arguments[2] ?? null;

        if ($path === '$') {
            $encoded = is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR);
            $redis->set($key, $encoded);
            return 'OK';
        }

        $document = json_decode((string) ($redis->get($key) ?: '{}'), true);
        if (!is_array($document)) {
            $document = [];
        }

        self::setByPath($document, $path, $value);
        $redis->set($key, json_encode($document, JSON_THROW_ON_ERROR));

        return 'OK';
    }

    /** @param list<mixed> $arguments */
    public static function get(object $redis, array $arguments, callable $native): mixed
    {
        $path = (string) ($arguments[1] ?? '$');

        $nativeResult = self::tryNative($native, 'JSON.GET');
        if ($nativeResult !== self::NATIVE_FAILED) {
            return self::normalizeGetResult($nativeResult, $path);
        }

        $key  = (string) ($arguments[0] ?? '');
        $raw  = $redis->get($key);

        if ($raw === null || $raw === false) {
            return null;
        }

        if ($path === '$') {
            return is_string($raw) ? $raw : $raw;
        }

        $document = json_decode((string) $raw, true);
        if (!is_array($document)) {
            return null;
        }

        return self::coerceJsonScalar(self::getByPath($document, $path));
    }

    private static function normalizeGetResult(mixed $result, string $path): mixed
    {
        if ($path === '$') {
            return $result;
        }

        return self::coerceJsonScalar(self::decodeJson($result));
    }

    private static function decodeJson(mixed $result): mixed
    {
        if (!is_string($result)) {
            return $result;
        }

        $trimmed = trim($result);
        if ($trimmed === '') {
            return $result;
        }

        $decoded = json_decode($trimmed, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $result;
        }

        if (is_array($decoded) && array_is_list($decoded) && count($decoded) === 1) {
            return $decoded[0];
        }

        return $decoded;
    }

    private static function coerceJsonScalar(mixed $value): mixed
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }

        if (!is_numeric($value)) {
            return $value;
        }

        return str_contains($value, '.') ? (float) $value : (int) $value;
    }

    private static function isUnknownCommand(\Throwable $e, string $command): bool
    {
        $message = strtoupper($e->getMessage());
        return str_contains($message, 'UNKNOWN COMMAND')
            && str_contains($message, strtoupper($command));
    }

    private static function tryNative(callable $native, string $command): mixed
    {
        try {
            $result = $native();
            if ($result === false || $result === null) {
                return self::NATIVE_FAILED;
            }

            return $result;
        } catch (\Throwable $e) {
            if (self::isUnknownCommand($e, $command)) {
                return self::NATIVE_FAILED;
            }

            throw $e;
        }
    }

    private static function normalizeSetResult(mixed $result): mixed
    {
        return $result === true ? 'OK' : $result;
    }

    private static function setByPath(array &$document, string $path, mixed $value): void
    {
        if ($path === '$') {
            $document = is_array($value) ? $value : ['value' => $value];
            return;
        }

        $segments = self::pathSegments($path);
        if ($segments === []) {
            return;
        }

        $cursor = &$document;
        foreach ($segments as $i => $segment) {
            if ($i === count($segments) - 1) {
                $cursor[$segment] = $value;
                return;
            }

            if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }
            $cursor = &$cursor[$segment];
        }
    }

    private static function getByPath(array $document, string $path): mixed
    {
        $segments = self::pathSegments($path);
        $cursor   = $document;

        foreach ($segments as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return null;
            }
            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    /** @return list<string> */
    private static function pathSegments(string $path): array
    {
        $path = trim($path);
        if ($path === '' || $path === '$') {
            return [];
        }

        $path = ltrim($path, '$.');

        return $path === '' ? [] : explode('.', $path);
    }
}

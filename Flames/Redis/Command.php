<?php
declare(strict_types=1);


namespace Flames\Redis;

/**
 * Maps phpredis-style method names to Redis command names.
 *
 * @internal
 */
final class Command
{
    /** @var array<string, string> */
    private const array ALIASES = [
        'delete'     => 'DEL',
        'disconnect' => 'QUIT',
        'send'       => 'SENTINEL',
        'jsonset'    => 'JSON.SET',
        'jsonget'    => 'JSON.GET',
    ];

    public static function fromMethod(string $method): string
    {
        $lower = strtolower($method);

        return self::ALIASES[$lower] ?? str_replace(' ', '', strtoupper(preg_replace('/(?<!^)[A-Z]/', ' $0', $method) ?? $method));
    }

    public static function shouldSerializeValue(string $command): bool
    {
        return in_array(strtoupper($command), [
            'SET', 'SETEX', 'PSETEX', 'SETNX', 'GETSET',
            'HSET', 'HSETNX',
        ], true);
    }

    public static function shouldDeserializeValue(string $command): bool
    {
        return in_array(strtoupper($command), [
            'GET', 'GETDEL', 'GETEX', 'GETSET',
            'HGET',
        ], true);
    }

    public static function shouldDeserializeList(string $command): bool
    {
        return in_array(strtoupper($command), [
            'MGET', 'HMGET', 'LPOP', 'RPOP', 'BLPOP', 'BRPOP',
        ], true);
    }

    public static function shouldDeserializeMap(string $command): bool
    {
        return in_array(strtoupper($command), [
            'HGETALL',
        ], true);
    }

    /** @param list<mixed> $args */
    public static function encodeArgs(string $command, array $args, bool $serialize): array
    {
        if (!$serialize || !self::shouldSerializeValue($command) || $args === []) {
            return $args;
        }

        $index = match (strtoupper($command)) {
            'SET'                  => 1,
            'HSET', 'HSETNX'       => 2,
            'SETEX', 'PSETEX'      => 2,
            default                => null,
        };

        if ($index !== null && isset($args[$index]) && Serializer::shouldEncode($args[$index])) {
            $args[$index] = Serializer::encode($args[$index]);
        }

        return $args;
    }

    public static function decodeResult(string $command, mixed $result, bool $serialize): mixed
    {
        if (!$serialize || $result === null || $result === false) {
            return $result;
        }

        $command = strtoupper($command);

        if (self::shouldDeserializeValue($command)) {
            return is_string($result) ? Serializer::decode($result) : $result;
        }

        if (self::shouldDeserializeList($command) && is_array($result)) {
            return Serializer::decodeList($result);
        }

        if (self::shouldDeserializeMap($command) && is_array($result)) {
            if (self::isAssociativeMap($result)) {
                return self::decodeAssociativeMap($result);
            }

            return Serializer::decodeMap($result);
        }

        if ($command === 'MGET' && is_array($result)) {
            return Serializer::decodeList($result);
        }

        return $result;
    }

    /** @param list<mixed> $arguments */
    public static function normalizeArguments(string $command, array $arguments): array
    {
        if ($arguments === []) {
            return $arguments;
        }

        $command = strtoupper($command);

        if ($command === 'EVAL' || $command === 'EVALSHA') {
            $script      = $arguments[0];
            $keysAndArgs = is_array($arguments[1] ?? null) ? $arguments[1] : [];
            $numKeys     = (int) ($arguments[2] ?? 0);

            return array_merge([$script, $numKeys], $keysAndArgs);
        }

        return match ($command) {
            'MGET' => self::flattenSingleArray($arguments),
            'DEL', 'UNLINK', 'EXISTS', 'TOUCH' => self::flattenSingleArray($arguments),
            'HMGET' => self::flattenHmgetArguments($arguments),
            'MSET', 'MSETNX' => self::flattenMsetArguments($arguments),
            default => $arguments,
        };
    }

    /** @param list<mixed> $arguments @return list<mixed> */
    private static function flattenSingleArray(array $arguments): array
    {
        if (count($arguments) === 1 && is_array($arguments[0])) {
            return array_values($arguments[0]);
        }

        return $arguments;
    }

    /** @param list<mixed> $arguments @return list<mixed> */
    private static function flattenHmgetArguments(array $arguments): array
    {
        if (count($arguments) >= 2 && is_array($arguments[1])) {
            return array_merge([$arguments[0]], array_values($arguments[1]));
        }

        return $arguments;
    }

    /** @param list<mixed> $arguments @return list<mixed> */
    private static function flattenMsetArguments(array $arguments): array
    {
        if (count($arguments) !== 1 || !is_array($arguments[0])) {
            return $arguments;
        }

        $flat = [];
        foreach ($arguments[0] as $key => $value) {
            $flat[] = $key;
            $flat[] = $value;
        }

        return $flat;
    }

    /** @param list<mixed> $arguments */
    public static function adaptPhpRedisArguments(string $method, array $arguments): array
    {
        return match (self::fromMethod($method)) {
            'MGET' => [count($arguments) === 1 && is_array($arguments[0]) ? $arguments[0] : $arguments],
            default => $arguments,
        };
    }

    private static function isAssociativeMap(array $values): bool
    {
        if ($values === []) {
            return false;
        }

        return array_keys($values) !== range(0, count($values) - 1);
    }

    /** @return array<string, mixed> */
    private static function decodeAssociativeMap(array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            $out[(string) $key] = is_string($value) ? Serializer::decode($value) : $value;
        }

        return $out;
    }
}

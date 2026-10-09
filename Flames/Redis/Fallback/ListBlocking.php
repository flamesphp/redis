<?php
declare(strict_types=1);


namespace Flames\Redis\Fallback;

/**
 * BLPOP/BRPOP fallback via timed polling (non-blocking LPOP/RPOP loop).
 *
 * @internal
 */
final class ListBlocking
{
    /** @param list<mixed> $arguments */
    public static function pop(object $redis, array $arguments, string $side, callable $native): mixed
    {
        try {
            $result = $native();
            if ($result !== false && $result !== null && $result !== []) {
                return $result;
            }
        } catch (\Throwable) {}

        $keys = self::keys($arguments);
        if ($keys === []) {
            return false;
        }

        $timeout = (float) ($arguments[1] ?? $arguments[count($keys)] ?? 1);
        if ($timeout < 0) {
            $timeout = 0;
        }

        $deadline = microtime(true) + $timeout;
        $pop      = $side === 'left' ? 'lPop' : 'rPop';

        do {
            foreach ($keys as $key) {
                $value = $redis->{$pop}($key);
                if ($value !== false && $value !== null) {
                    return [$key, $value];
                }
            }

            if ($timeout === 0.0) {
                break;
            }

            usleep(50_000);
        } while (microtime(true) < $deadline);

        return false;
    }

    /** @param list<mixed> $arguments @return list<string> */
    private static function keys(array $arguments): array
    {
        if ($arguments === []) {
            return [];
        }

        if (is_array($arguments[0])) {
            return array_map(strval(...), $arguments[0]);
        }

        $keys = [];
        foreach ($arguments as $i => $argument) {
            if ($i === count($arguments) - 1 && (is_int($argument) || is_float($argument))) {
                continue;
            }
            $keys[] = (string) $argument;
        }

        return $keys;
    }
}

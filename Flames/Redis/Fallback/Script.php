<?php
declare(strict_types=1);


namespace Flames\Redis\Fallback;

/**
 * EVAL fallbacks for engines with limited Lua (e.g. Kvrocks) or simple scripts.
 *
 * @internal
 */
final class Script
{
    /** @param list<mixed> $arguments */
    public static function eval(object $redis, array $arguments, callable $native): mixed
    {
        try {
            return $native();
        } catch (\Throwable $e) {
            $simulated = self::simulate($redis, $arguments);
            if ($simulated !== self::NO_MATCH) {
                return $simulated;
            }
            throw $e;
        }
    }

    private const string NO_MATCH = '__flames_no_match__';

    /** @param list<mixed> $arguments */
    private static function simulate(object $redis, array $arguments): mixed
    {
        $script  = trim((string) ($arguments[0] ?? ''));
        $params  = is_array($arguments[1] ?? null) ? $arguments[1] : [];
        $numKeys = (int) ($arguments[2] ?? 0);

        $keys = array_slice($params, 0, $numKeys);
        $argv = array_slice($params, $numKeys);

        if (preg_match('/^return\s+ARGV\[(\d+)]\s*;?\s*$/i', $script, $matches) === 1) {
            $index = (int) $matches[1] - 1;
            return $argv[$index] ?? null;
        }

        if (preg_match('/return\s+redis\.call\(\s*[\'"]GET[\'"]\s*,\s*KEYS\[1]\s*\)\s*;?\s*$/i', $script) === 1) {
            $key = $keys[0] ?? null;
            return $key !== null ? $redis->get($key) : null;
        }

        if (preg_match('/return\s+redis\.call\(\s*[\'"]SET[\'"]\s*,\s*KEYS\[1]\s*,\s*ARGV\[1]\s*\)\s*;?\s*$/i', $script) === 1) {
            $key = $keys[0] ?? null;
            if ($key === null) {
                return null;
            }
            $redis->set($key, $argv[0] ?? null);
            return 'OK';
        }

        return self::NO_MATCH;
    }
}

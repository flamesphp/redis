<?php
declare(strict_types=1);


namespace Flames\Redis;

/**
 * Tracks open Redis wrapper instances for graceful shutdown.
 *
 * @internal
 */
final class Pool
{
    /** @var array<int, Redis> */
    private static array $open = [];

    public static function track(Redis $redis): void
    {
        self::$open[spl_object_id($redis)] = $redis;
    }

    public static function forget(Redis $redis): void
    {
        unset(self::$open[spl_object_id($redis)]);
    }

    public static function closeAll(): void
    {
        foreach (self::$open as $redis) {
            try {
                $redis->close();
            } catch (\Throwable) {}
        }

        self::$open = [];
    }
}

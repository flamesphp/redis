<?php
declare(strict_types=1);


namespace Flames\Redis\Fallback;

/**
 * SUBSCRIBE/PUBLISH fallbacks via per-channel list queues.
 *
 * When native pub/sub is unavailable or unsuitable (blocking, no subscribers),
 * messages are stored at `_flames:pubsub:{channel}` and consumed with LPOP polling.
 *
 * @internal
 */
final class PubSub
{
    /** @param array|string $channels */
    public static function subscribeOnce(object $redis, array|string $channels, float $timeout = 1.0): ?array
    {
        $channels = is_array($channels) ? array_map(strval(...), $channels) : [(string) $channels];
        if ($channels === []) {
            return null;
        }

        return self::listenViaQueue($redis, $channels, $timeout);
    }

    public static function publish(object $redis, string $channel, string $message, callable $native): int
    {
        $receivers = 0;

        try {
            $receivers = (int) $native();
        } catch (\Throwable) {}

        try {
            $redis->rPush(self::queueKey($channel), $message);
        } catch (\Throwable) {}

        return $receivers;
    }

    /** @param list<string> $channels @return array{0: string, 1: string}|null */
    public static function listenViaQueue(object $redis, array $channels, float $timeout): ?array
    {
        $deadline = microtime(true) + max(0.0, $timeout);

        do {
            foreach ($channels as $channel) {
                $value = $redis->lPop(self::queueKey($channel));
                if ($value !== false && $value !== null) {
                    return [$channel, (string) $value];
                }
            }

            if ($timeout <= 0) {
                break;
            }

            usleep(50_000);
        } while (microtime(true) < $deadline);

        return null;
    }

    public static function queueKey(string $channel): string
    {
        return '_flames:pubsub:' . $channel;
    }

    /** @param list<mixed> $arguments @return list<string> */
    public static function channels(array $arguments): array
    {
        if ($arguments === []) {
            return [];
        }

        if (is_array($arguments[0])) {
            return array_map(strval(...), $arguments[0]);
        }

        if (is_string($arguments[0])) {
            return [(string) $arguments[0]];
        }

        return [];
    }
}

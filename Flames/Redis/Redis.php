<?php
declare(strict_types=1);


namespace Flames\Redis;

use Flames\Redis\Redis\Auto;

/**
 * Redis client with automatic backend selection.
 *
 * Uses the native phpredis extension when available, otherwise falls back to
 * a pure-PHP RESP implementation. Backend is chosen once at class load time
 * via the Auto trait — no per-call extension checks.
 *
 * Connection names map to DATABASE_MEMORY_{NAME}_* env keys
 * (e.g. 'redis', 'keydb', 'valkey'). Use 'default' to resolve
 * DATABASE_MEMORY_DEFAULT.
 *
 * Optional $port and $password override the values from .env for that connection.
 * Pass $password = '' to connect without authentication.
 *
 * @method mixed get(string $key)
 * @method mixed set(string $key, mixed $value, mixed ...$options)
 * @method int|false del(string|array $key, string ...$keys)
 * @method bool exists(string $key, string ...$keys)
 * @method int expire(string $key, int $seconds)
 * @method mixed hGet(string $key, string $field)
 * @method int|false hSet(string $key, string $field, mixed $value)
 * @method array hGetAll(string $key)
 * @method int lPush(string $key, mixed ...$values)
 * @method int rPush(string $key, mixed ...$values)
 * @method mixed lPop(string $key)
 * @method mixed rPop(string $key)
 * @method array blPop(string|array $keys, int|float $timeout)
 * @method array brPop(string|array $keys, int|float $timeout)
 * @method int publish(string $channel, string $message)
 * @method mixed eval(string $script, array $args = [], int $numKeys = 0)
 * @method mixed jsonSet(string $key, string $path, mixed $value)
 * @method mixed jsonGet(string $key, string $path = '$')
 * @method array{0: string, 1: string}|null subscribeOnce(array|string $channels, float $timeout = 1.0)
 * @method array scan(?int &$iterator, ?string $pattern = null, int $count = 0)
 * @method self multi(int $mode = 0)
 * @method list<mixed> exec()
 * @method bool discard()
 * @method self pipeline()
 * @method list<mixed> executePipeline()
 */
final class Redis
{
    use Auto;
}

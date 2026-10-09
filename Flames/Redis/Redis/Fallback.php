<?php
declare(strict_types=1);


namespace Flames\Redis\Redis;

use Flames\Redis\Fallback\Json;
use Flames\Redis\Fallback\PubSub;

/**
 * Cross-engine command fallbacks (RedisJSON, blocking lists, pub/sub, Lua).
 *
 * @internal
 */
trait Fallback
{
    public function jsonSet(string $key, string $path, mixed $value): mixed
    {
        $encoded = is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR);

        return Json::set(
            $this,
            [$key, $path, $encoded],
            fn () => $this->rawCommand('JSON.SET', $key, $path, $encoded),
        );
    }

    public function jsonGet(string $key, string $path = '$'): mixed
    {
        return Json::get(
            $this,
            [$key, $path],
            fn () => $this->rawCommand('JSON.GET', $key, $path),
        );
    }

    /** @param array<string>|string $channels @return array{0: string, 1: string}|null */
    public function subscribeOnce(array|string $channels, float $timeout = 1.0): ?array
    {
        return PubSub::subscribeOnce($this, $channels, $timeout);
    }
}

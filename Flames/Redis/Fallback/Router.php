<?php
declare(strict_types=1);


namespace Flames\Redis\Fallback;

use Flames\Redis\Command;

/**
 * Routes Redis commands to native drivers or cross-engine fallbacks.
 *
 * @internal
 */
final class Router
{
    public static function dispatch(object $redis, string $method, array $arguments, callable $native): mixed
    {
        $command = Command::fromMethod($method);

        return match ($command) {
            'JSON.SET'  => Json::set($redis, $arguments, $native),
            'JSON.GET'  => Json::get($redis, $arguments, $native),
            'BLPOP'     => ListBlocking::pop($redis, $arguments, 'left', $native),
            'BRPOP'     => ListBlocking::pop($redis, $arguments, 'right', $native),
            'PUBLISH'   => PubSub::publish($redis, (string) ($arguments[0] ?? ''), (string) ($arguments[1] ?? ''), $native),
            'SUBSCRIBE' => PubSub::subscribeOnce($redis, PubSub::channels($arguments), (float) ($arguments[1] ?? 1.0)),
            'EVAL'      => Script::eval($redis, $arguments, $native),
            default     => $native(),
        };
    }
}

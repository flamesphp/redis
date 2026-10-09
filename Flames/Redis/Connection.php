<?php
declare(strict_types=1);


namespace Flames\Redis;

use Error;
use Flames\Env\Env;

/**
 * Resolves a named memory-engine connection from .env (DATABASE_MEMORY_*).
 *
 * @internal
 */
final readonly class Connection
{
    /** Drivers that speak the Redis wire protocol. */
    private const array REDIS_PROTOCOL_DRIVERS = [
        'redis',
        'keydb',
        'valkey',
        'dragonfly',
        'kvrocks',
    ];

    private function __construct(public string  $name, public string  $driver, public string  $host, public int     $port, public ?string $password, public int     $database, public float   $timeout, public float   $readTimeout)
    {
    }

    public static function resolve(
        string  $connection = 'default',
        ?int    $port = null,
        ?string $password = null,
    ): self {
        $name = self::_normalizeName($connection);

        $driver = Env::get('DATABASE_MEMORY_' . strtoupper($name) . '_DRIVER');
        if ($driver === null || $driver === '') {
            $driver = $name;
        }

        $driver = strtolower((string) $driver);

        if (!in_array($driver, self::REDIS_PROTOCOL_DRIVERS, true)) {
            throw new Error(
                "Connection '{$name}' uses driver '{$driver}' which is not Redis-protocol compatible. "
                . 'Supported: ' . implode(', ', self::REDIS_PROTOCOL_DRIVERS) . '.'
            );
        }

        $prefix = 'DATABASE_MEMORY_' . strtoupper($name) . '_';

        $host = Env::get($prefix . 'HOST');
        if ($host === null || $host === '') {
            throw new Error("Missing env key {$prefix}HOST for Redis connection '{$name}'.");
        }

        $host = (string) $host;

        $configuredPort = Env::get($prefix . 'PORT') ?? Env::get($prefix . 'PORT_FORWARDED');

        $resolvedPort = $port ?? self::_resolvePort($host, $driver, $configuredPort);
        if ($resolvedPort < 1 || $resolvedPort > 65535) {
            throw new Error("Invalid port for Redis connection '{$name}': {$resolvedPort}.");
        }

        if ($password !== null) {
            $resolvedPassword = $password === '' ? null : $password;
        } else {
            $resolvedPassword = Env::get($prefix . 'PASSWORD');
            if ($resolvedPassword === '') {
                $resolvedPassword = null;
            } else {
                $resolvedPassword = $resolvedPassword !== null ? (string) $resolvedPassword : null;
            }
        }

        $database = (int) (Env::get($prefix . 'DATABASE') ?? 0);

        $timeout = (float) (Env::get($prefix . 'TIMEOUT') ?? 2.0);
        $readTimeout = (float) (Env::get($prefix . 'READ_TIMEOUT') ?? $timeout);

        return new self(
            $name,
            $driver,
            $host,
            $resolvedPort,
            $resolvedPassword,
            $database,
            $timeout,
            $readTimeout,
        );
    }

    private static function _resolvePort(string $host, string $driver, mixed $configuredPort): int
    {
        if (class_exists(\Flames\Orm\Database\ConnectionPort::class)) {
            return \Flames\Orm\Database\ConnectionPort::resolve($host, $driver, $configuredPort);
        }

        $host       = strtolower(trim($host));
        $configured = (int) ($configuredPort ?? 0);

        if (in_array($host, ['redis', 'keydb', 'valkey', 'dragonfly'], true)) {
            return 6379;
        }

        if ($host === 'kvrocks') {
            return 6666;
        }

        if ($configured > 0) {
            return $configured;
        }

        return match ($driver) {
            'kvrocks' => 6666,
            default   => 6379,
        };
    }

    public static function resolveName(string $connection = 'default'): string
    {
        return self::_normalizeName($connection);
    }

    private static function _normalizeName(string $connection): string
    {
        $connection = strtolower(trim($connection));

        if ($connection === '' || $connection === 'default') {
            $default = Env::get('DATABASE_MEMORY_DEFAULT');
            if ($default === null || $default === '') {
                throw new Error('DATABASE_MEMORY_DEFAULT is not set.');
            }
            return strtolower((string) $default);
        }

        return $connection;
    }
}

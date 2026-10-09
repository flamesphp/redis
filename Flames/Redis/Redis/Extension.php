<?php
declare(strict_types=1);


namespace Flames\Redis\Redis;

use Error;
use Flames\Redis\Command;
use Flames\Redis\Connection;
use Flames\Redis\Pool;
use Flames\Redis\Serializer;

/**
 * phpredis (\Redis) backend.
 *
 * @internal
 */
trait Extension
{
    use Fallback;

    protected Connection $connection;
    protected \Redis       $client;

    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $queued = [];

    public function __construct(
        string  $connection = 'default',
        ?int    $port = null,
        ?string $password = null,
    ) {
        if (!extension_loaded('redis')) {
            throw new Error('Redis extension is not loaded.');
        }

        $this->connection = Connection::resolve($connection, $port, $password);
        $this->client     = new \Redis();

        if ($this->client->connect(
            $this->connection->host,
            $this->connection->port,
            $this->connection->timeout,
        ) !== true) {
            throw new Error(
                "Redis connection to {$this->connection->host}:{$this->connection->port} failed."
            );
        }

        if ($this->connection->readTimeout > 0) {
            $this->client->setOption(\Redis::OPT_READ_TIMEOUT, (string) $this->connection->readTimeout);
        }

        if ($this->connection->password !== null) {
            if ($this->client->auth($this->connection->password) !== true) {
                throw new Error('Redis AUTH failed.');
            }
        }

        $this->client->select($this->connection->database);

        $this->_configureSerializer();

        Pool::track($this);
    }

    public function connection(): Connection
    {
        return $this->connection;
    }

    public function client(): \Redis
    {
        return $this->client;
    }

    public function usesIgbinary(): bool
    {
        return Serializer::usesIgbinary();
    }

    public function close(): void
    {
        Pool::forget($this);

        try {
            if (isset($this->client) && $this->client->isConnected()) {
                $this->client->close();
            }
        } catch (\Throwable) {}
    }

    public function ping(?string $message = null): mixed
    {
        return $message === null
            ? $this->client->ping()
            : $this->client->ping($message);
    }

    public function rawCommand(string ...$arguments): mixed
    {
        return $this->client->rawCommand(...$arguments);
    }

    public function type(string $key): string
    {
        return self::typeName($this->client->type($key));
    }

    public function multi(int $mode = 0): self
    {
        $this->queued = [];
        $this->client->multi($mode === 0 ? \Redis::MULTI : $mode);
        return $this;
    }

    /** @return list<mixed> */
    public function exec(): array
    {
        $results = $this->client->exec();
        $queued  = $this->queued;
        $this->queued = [];

        if (!is_array($results)) {
            return [];
        }

        $out = [];
        foreach ($results as $i => $result) {
            $command = $queued[$i][0] ?? '';
            $out[]   = $command !== ''
                ? Command::decodeResult($command, $result, true)
                : $result;
        }

        return $out;
    }

    public function discard(): bool
    {
        $this->queued = [];
        return $this->client->discard() === true;
    }

    public function pipeline(): self
    {
        $this->queued = [];
        $this->client->multi(\Redis::PIPELINE);
        return $this;
    }

    /** @return list<mixed> */
    public function executePipeline(): array
    {
        return $this->exec();
    }

    public function __call(string $method, array $arguments): mixed
    {
        return \Flames\Redis\Fallback\Router::dispatch(
            $this,
            $method,
            $arguments,
            fn () => $this->callNative($method, $arguments),
        );
    }

    /** @param list<mixed> $arguments */
    protected function callNative(string $method, array $arguments): mixed
    {
        if (!method_exists($this->client, $method)) {
            throw new Error("Redis method '{$method}' is not available on the phpredis extension.");
        }

        $command   = Command::fromMethod($method);
        $arguments = Command::normalizeArguments($command, $arguments);
        $arguments = Command::encodeArgs($command, $arguments, true);
        $arguments = Command::adaptPhpRedisArguments($method, $arguments);
        $mode      = $this->client->getMode();

        if ($mode !== \Redis::ATOMIC) {
            $this->queued[] = [$command, $arguments];
        }

        $result = $this->client->{$method}(...$arguments);

        if ($mode === \Redis::ATOMIC) {
            return Command::decodeResult($command, $result, true);
        }

        return $result;
    }

    private function _configureSerializer(): void
    {
        $this->client->setOption(\Redis::OPT_SERIALIZER, \Redis::SERIALIZER_NONE);
    }

    private static function typeName(int|string|false $type): string
    {
        return match ((int) $type) {
            \Redis::REDIS_STRING => 'string',
            \Redis::REDIS_SET    => 'set',
            \Redis::REDIS_LIST   => 'list',
            \Redis::REDIS_ZSET   => 'zset',
            \Redis::REDIS_HASH   => 'hash',
            \Redis::REDIS_STREAM => 'stream',
            default              => (string) $type,
        };
    }

    public function __destruct()
    {
        $this->close();
    }
}

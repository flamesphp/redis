<?php
declare(strict_types=1);


namespace Flames\Redis\Redis;

use Error;
use Flames\Redis\Client\Php as PhpClient;
use Flames\Redis\Connection;
use Flames\Redis\Pool;
use Flames\Redis\Serializer;

/**
 * Pure-PHP RESP backend (Predis-style API surface via __call).
 *
 * @internal
 */
trait Php
{
    use Fallback;

    protected Connection $connection;
    protected PhpClient  $client;

    public function __construct(
        string  $connection = 'default',
        ?int    $port = null,
        ?string $password = null,
    ) {
        $this->connection = Connection::resolve($connection, $port, $password);
        $this->client     = new PhpClient($this->connection);
        $this->client->connect();

        Pool::track($this);
    }

    public function connection(): Connection
    {
        return $this->connection;
    }

    public function client(): PhpClient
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
            $this->client->close();
        } catch (\Throwable) {}
    }

    public function ping(?string $message = null): mixed
    {
        return $message === null
            ? $this->client->command('PING')
            : $this->client->command('PING', [$message]);
    }

    public function rawCommand(string ...$arguments): mixed
    {
        return $this->client->rawCommand(...$arguments);
    }

    public function multi(int $mode = 0): self
    {
        $this->client->multi($mode);
        return $this;
    }

    /** @return list<mixed> */
    public function exec(): array
    {
        return $this->client->exec();
    }

    public function discard(): bool
    {
        return $this->client->discard();
    }

    public function pipeline(): self
    {
        $this->client->pipeline();
        return $this;
    }

    /** @return list<mixed> */
    public function executePipeline(): array
    {
        return $this->client->executePipeline();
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

    protected function callNative(string $method, array $arguments): mixed
    {
        if (method_exists($this->client, $method)) {
            return $this->client->{$method}(...$arguments);
        }

        return $this->client->__call($method, $arguments);
    }

    public function __destruct()
    {
        $this->close();
    }
}

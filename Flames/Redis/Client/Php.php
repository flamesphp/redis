<?php
declare(strict_types=1);


namespace Flames\Redis\Client;

use Error;
use Flames\Redis\Command;
use Flames\Redis\Connection;
use Flames\Redis\Serializer;

/**
 * Pure-PHP Redis client using the RESP protocol.
 *
 * @internal
 */
final class Php
{
    /** @var resource|null */
    private $socket = null;

    private bool $connected = false;
    private bool $serialize = true;

    /** @var 'multi'|'pipeline'|null */
    private ?string $mode = null;

    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $queued = [];

    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function connect(): void
    {
        if ($this->connected) {
            return;
        }

        $errno  = 0;
        $errstr = '';

        $socket = @stream_socket_client(
            'tcp://' . $this->connection->host . ':' . $this->connection->port,
            $errno,
            $errstr,
            $this->connection->timeout,
            STREAM_CLIENT_CONNECT,
        );

        if ($socket === false) {
            throw new Error(
                "Redis connection to {$this->connection->host}:{$this->connection->port} failed: [{$errno}] {$errstr}"
            );
        }

        stream_set_timeout($socket, (int) $this->connection->readTimeout, (int) (($this->connection->readTimeout - (int) $this->connection->readTimeout) * 1_000_000));

        $this->socket    = $socket;
        $this->connected = true;

        if ($this->connection->password !== null) {
            $this->command('AUTH', [$this->connection->password]);
        }

        $this->command('SELECT', [$this->connection->database]);
    }

    public function close(): void
    {
        if ($this->socket !== null) {
            @fclose($this->socket);
            $this->socket = null;
        }
        $this->connected = false;
        $this->mode      = null;
        $this->queued    = [];
    }

    public function isConnected(): bool
    {
        return $this->connected && $this->socket !== null;
    }

    public function setSerializer(bool $enabled): void
    {
        $this->serialize = $enabled;
    }

    public function usesIgbinary(): bool
    {
        return Serializer::usesIgbinary();
    }

    /** @param list<mixed> $arguments */
    public function command(string $name, array $arguments = []): mixed
    {
        $this->connect();

        $command   = strtoupper($name);
        $arguments = Command::normalizeArguments($command, $arguments);
        $args      = Command::encodeArgs($command, $arguments, $this->serialize);

        if ($this->mode === 'pipeline') {
            $this->queued[] = [$command, $args];
            return $this;
        }

        if ($this->mode === 'multi') {
            $this->_write([$command, ...$args]);
            $this->_read();
            $this->queued[] = [$command, $args];
            return $this;
        }

        $this->_write([$command, ...$args]);
        $result = $this->_read();

        return Command::decodeResult($command, $result, $this->serialize);
    }

    public function rawCommand(string ...$arguments): mixed
    {
        $this->connect();

        if ($arguments === []) {
            throw new Error('rawCommand() requires at least one argument.');
        }

        $command = strtoupper(array_shift($arguments));

        if ($this->mode === 'pipeline') {
            $this->queued[] = [$command, $arguments];
            return $this;
        }

        if ($this->mode === 'multi') {
            $this->_write([$command, ...$arguments]);
            $this->_read();
            $this->queued[] = [$command, $arguments];
            return $this;
        }

        $this->_write([$command, ...$arguments]);
        return $this->_read();
    }

    public function multi(int $mode = 0): self
    {
        $this->connect();
        $this->_write(['MULTI']);
        $this->_read();
        $this->mode   = 'multi';
        $this->queued = [];
        return $this;
    }

    /** @return list<mixed> */
    public function exec(): array
    {
        if ($this->mode !== 'multi') {
            throw new Error('exec() called without multi().');
        }

        $this->_write(['EXEC']);
        $results = $this->_read();

        $queued     = $this->queued;
        $this->mode   = null;
        $this->queued = [];

        if (!is_array($results)) {
            return [];
        }

        $out = [];
        foreach ($results as $i => $result) {
            $cmd   = $queued[$i][0] ?? '';
            $out[] = Command::decodeResult($cmd, $result, $this->serialize);
        }

        return $out;
    }

    public function discard(): bool
    {
        if ($this->mode !== 'multi') {
            throw new Error('discard() called without multi().');
        }

        $this->mode   = null;
        $this->queued = [];

        $this->_write(['DISCARD']);
        $result = $this->_read();

        return $result === 'OK';
    }

    public function pipeline(): self
    {
        $this->mode   = 'pipeline';
        $this->queued = [];
        return $this;
    }

    /** @return list<mixed> */
    public function executePipeline(): array
    {
        if ($this->mode !== 'pipeline') {
            throw new Error('executePipeline() called without pipeline().');
        }

        $queued = $this->queued;
        $this->mode   = null;
        $this->queued = [];

        foreach ($queued as [$command, $args]) {
            $this->_write([$command, ...$args]);
        }

        $out = [];
        foreach ($queued as [$command, $args]) {
            unset($args);
            $result = $this->_read();
            $out[]  = Command::decodeResult($command, $result, $this->serialize);
        }

        return $out;
    }

    /** @param list<mixed> $arguments */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->command(Command::fromMethod($method), $arguments);
    }

    /** @param list<mixed> $parts */
    private function _write(array $parts): void
    {
        if ($this->socket === null) {
            throw new Error('Redis socket is not connected.');
        }

        $buffer = '*' . count($parts) . "\r\n";

        foreach ($parts as $part) {
            if ($part === null) {
                $buffer .= "$-1\r\n";
                continue;
            }

            if (is_bool($part)) {
                $part = $part ? '1' : '0';
            } elseif (is_int($part) || is_float($part)) {
                $part = (string) $part;
            } elseif (!is_string($part)) {
                $part = Serializer::encode($part);
            }

            $buffer .= '$' . strlen($part) . "\r\n" . $part . "\r\n";
        }

        $written = @fwrite($this->socket, $buffer);
        if ($written === false || $written !== strlen($buffer)) {
            throw new Error('Failed to write to Redis socket.');
        }
    }

    private function _read(): mixed
    {
        if ($this->socket === null) {
            throw new Error('Redis socket is not connected.');
        }

        $line = fgets($this->socket);
        if ($line === false) {
            throw new Error('Failed to read from Redis socket.');
        }

        return match ($line[0]) {
            '+' => rtrim(substr($line, 1), "\r\n"),
            '-' => throw new Error('Redis error: ' . rtrim(substr($line, 1), "\r\n")),
            ':' => (int) rtrim(substr($line, 1), "\r\n"),
            '$' => $this->_readBulk((int) rtrim(substr($line, 1), "\r\n")),
            '*' => $this->_readArray((int) rtrim(substr($line, 1), "\r\n")),
            default => throw new Error('Invalid Redis protocol response.'),
        };
    }

    private function _readBulk(int $length): ?string
    {
        if ($length === -1) {
            return null;
        }

        if ($this->socket === null) {
            throw new Error('Redis socket is not connected.');
        }

        $remaining = $length + 2;
        $data      = '';

        while ($remaining > 0) {
            $chunk = fread($this->socket, $remaining);
            if ($chunk === false || $chunk === '') {
                throw new Error('Failed to read bulk string from Redis socket.');
            }
            $data .= $chunk;
            $remaining -= strlen($chunk);
        }

        return substr($data, 0, $length);
    }

    /** @return list<mixed>|null */
    private function _readArray(int $count): ?array
    {
        if ($count === -1) {
            return null;
        }

        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = $this->_read();
        }
        return $items;
    }

    public function __destruct()
    {
        $this->close();
    }
}

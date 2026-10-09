# Flames: Redis

Redis client for Flames with automatic backend selection.

- **Native backend** — uses the [phpredis](https://github.com/phpredis/phpredis) extension when `ext-redis` is loaded.
- **Pure-PHP backend** — RESP protocol client when the extension is not available (Predis-style method names via `__call`).
- **Auto trait** — backend is chosen once at class load time; no per-request extension checks.
- **Igbinary** — when `ext-igbinary` is available, values are serialized with igbinary (phpredis `OPT_SERIALIZER_IGBINARY` or prefixed payloads on the PHP backend).

## Usage

Connections are resolved from `.env` keys `DATABASE_MEMORY_{NAME}_*`. Use the connection name (e.g. `redis`, `keydb`, `valkey`, `kvrocks`, `dragonfly`) or `default` to follow `DATABASE_MEMORY_DEFAULT`.

```php
use Flames\Redis\Redis;

$redis = new Redis('redis');

$redis = new Redis('redis', port: 6380);
$redis = new Redis('redis', password: 'custom-secret');
$redis = new Redis('redis', port: 6380, password: 'custom-secret');

// Sem senha (override explícito)
$redis = new Redis('redis', password: '');

$redis->set('user:1', ['name' => 'Kazz', 'role' => 'admin']);
$user = $redis->get('user:1');

$redis->hSet('session:abc', 'user_id', 42);
$redis->expire('session:abc', 3600);

if ($redis->ping() !== '+PONG' && $redis->ping() !== true && $redis->ping() !== 'PONG') {
    throw new \RuntimeException('Redis unavailable');
}

$redis->close();
```

### Default connection

```php
// Uses DATABASE_MEMORY_DEFAULT (e.g. kvrocks)
$cache = new Redis('default');
```

### Raw commands

```php
$redis->rawCommand('SET', 'key', 'value');
$redis->rawCommand('SET', 'doc', '{"a":1}');
```

### Cross-engine fallbacks

Like the ORM query builder, commands that differ between engines are routed through fallbacks when native support is missing:

| Command | Fallback |
|---------|----------|
| `JSON.SET` / `JSON.GET` | `SET`/`GET` + JSON encode/decode |
| `BLPOP` / `BRPOP` | timed `LPOP`/`RPOP` polling |
| `PUBLISH` / `SUBSCRIBE` | per-channel list queue (`subscribeOnce()`) |
| `EVAL` | simple Lua patterns simulated in PHP (e.g. Kvrocks) |

```php
$redis->jsonSet('doc', '$', ['a' => 1]);
$level = $redis->jsonGet('doc', '$.a');

$message = $redis->subscribeOnce('events', 1.0);
```

### Pipeline (pure-PHP backend)

```php
$redis->pipeline();
$redis->set('a', 1);
$redis->set('b', 2);
$results = $redis->executePipeline();
```

## Environment variables

For connection name `redis`:

| Key | Example |
|-----|---------|
| `DATABASE_MEMORY_REDIS_HOST` | `redis` |
| `DATABASE_MEMORY_REDIS_PORT` | `6380` |
| `DATABASE_MEMORY_REDIS_PASSWORD` | `password` |
| `DATABASE_MEMORY_REDIS_DATABASE` | `0` (optional) |
| `DATABASE_MEMORY_REDIS_TIMEOUT` | `2.0` (optional, seconds) |
| `DATABASE_MEMORY_REDIS_READ_TIMEOUT` | `2.0` (optional, seconds) |

Supported Redis-protocol drivers: `redis`, `keydb`, `valkey`, `dragonfly`, `kvrocks`.

## Architecture

```
Flames\Redis\Redis
  └── Redis\Auto          (if ext-redis → Extension, else → Php)
        ├── Redis\Fallback    (jsonSet, jsonGet, subscribeOnce)
        ├── Redis\Extension   → \Redis (phpredis)
        └── Redis\Php           → Client\Php (RESP)
              └── Fallback\Router  (JSON, BLPOP, pub/sub, EVAL)
```

All Redis commands are available through `__call` with phpredis-style method names (`zRevRangeByScore`, `hGetAll`, `xAdd`, etc.).

<?php
declare(strict_types=1);


namespace Flames\Redis\Redis;

if (extension_loaded('redis')) {
    /**
     * Selects the phpredis extension backend at load time.
     *
     * @internal
     */
    trait Auto
    {
        use Extension;
    }
} else {
    /**
     * Selects the pure-PHP RESP backend at load time.
     *
     * @internal
     */
    trait Auto
    {
        use Php;
    }
}

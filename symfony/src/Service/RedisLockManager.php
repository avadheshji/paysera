<?php

namespace App\Service;

use Psr\Log\LoggerInterface;

class RedisLockManager
{
    private const LOCK_TTL_MS = 10000;

    public function __construct(
        private readonly \Redis $redis,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return string lock token
     */
    public function acquire(string $key): string
    {
        $token = bin2hex(random_bytes(16));
        $start = microtime(true);

        while ((microtime(true) - $start) < (self::LOCK_TTL_MS / 1000)) {
            $acquired = $this->redis->set($key, $token, ['NX', 'PX' => self::LOCK_TTL_MS]);
            if ($acquired) {
                return $token;
            }
            usleep(100_000);
        }

        $this->logger->warning('Failed to acquire Redis lock', ['key' => $key]);
        throw new \RuntimeException('Could not acquire lock, please retry');
    }

    public function release(string $key, string $token): void
    {
        $lua = <<<LUA
        if redis.call("get", KEYS[1]) == ARGV[1] then
            return redis.call("del", KEYS[1])
        end
        return 0
        LUA;

        $this->redis->eval($lua, [$key, $token], 1);
    }
}


<?php

namespace App\Factory;

class RedisFactory
{
    public static function create(string $dsn): \Redis
    {
        $url = parse_url($dsn);
        if ($url === false || !isset($url['host'])) {
            throw new \InvalidArgumentException('Invalid REDIS_URL provided');
        }

        $host = $url['host'];
        $port = $url['port'] ?? 6379;
        $password = $url['pass'] ?? null;

        $redis = new \Redis();
        $redis->connect($host, $port, 2.5);
        if ($password) {
            $redis->auth($password);
        }

        return $redis;
    }
}


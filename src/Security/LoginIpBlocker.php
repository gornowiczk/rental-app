<?php

namespace App\Security;

use Psr\Cache\CacheItemPoolInterface;

class LoginIpBlocker
{
    public const MAX_FAILURES = 8;
    public const FAILURE_WINDOW_SECONDS = 600;
    public const BLOCK_SECONDS = 900;

    public function __construct(
        private CacheItemPoolInterface $cache
    ) {}

    public function isBlocked(?string $ip): bool
    {
        return $ip && $this->cache->getItem($this->key('login_ip_block', $ip))->isHit();
    }

    public function block(?string $ip, int $ttlSeconds = self::BLOCK_SECONDS): void
    {
        if (!$ip) {
            return;
        }

        $item = $this->cache->getItem($this->key('login_ip_block', $ip));
        $item->set(true);
        $item->expiresAfter($ttlSeconds);
        $this->cache->save($item);
    }

    public function unblock(?string $ip): void
    {
        if (!$ip) {
            return;
        }

        $this->cache->deleteItems([
            $this->key('login_ip_block', $ip),
            $this->key('login_fail_count', $ip),
        ]);
    }

    /** Zapisuje nieudaną próbę i zwraca liczbę prób w bieżącym oknie. */
    public function registerFailure(string $ip): int
    {
        $item = $this->cache->getItem($this->key('login_fail_count', $ip));
        $count = ($item->isHit() ? (int) $item->get() : 0) + 1;
        $item->set($count);
        $item->expiresAfter(self::FAILURE_WINDOW_SECONDS);
        $this->cache->save($item);

        return $count;
    }

    // Adres IPv6 zawiera znaki niedozwolone w kluczach PSR-6, dlatego jest haszowany.
    private function key(string $prefix, string $ip): string
    {
        return $prefix . '.' . hash('sha256', $ip);
    }
}

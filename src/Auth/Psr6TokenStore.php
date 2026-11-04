<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Auth;

use BetoCampoy\Champs\SicrediSdk\Contracts\TokenStoreInterface;
use Psr\Cache\CacheItemPoolInterface;

/** Guarda o token em qualquer cache PSR-6 (ex.: o `cache.app` do Symfony). */
final class Psr6TokenStore implements TokenStoreInterface
{
    public function __construct(private readonly CacheItemPoolInterface $cache) {}

    public function get(string $key): ?AccessToken
    {
        $item = $this->cache->getItem($key);
        if (!$item->isHit() || !is_array($item->get())) {
            return null;
        }

        return AccessToken::fromArray($item->get());
    }

    public function save(string $key, AccessToken $token, int $ttlSeconds): void
    {
        $item = $this->cache->getItem($key);
        $item->set($token->toArray());
        $item->expiresAfter($ttlSeconds);
        $this->cache->save($item);
    }

    public function delete(string $key): void
    {
        $this->cache->deleteItem($key);
    }
}

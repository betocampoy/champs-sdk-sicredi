<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Auth;

use BetoCampoy\Champs\SicrediSdk\Contracts\TokenStoreInterface;

/** Vale só para o processo atual: serve para testes e comandos curtos. */
final class InMemoryTokenStore implements TokenStoreInterface
{
    /** @var array<string, AccessToken> */
    private array $tokens = [];

    public function get(string $key): ?AccessToken
    {
        return $this->tokens[$key] ?? null;
    }

    public function save(string $key, AccessToken $token, int $ttlSeconds): void
    {
        $this->tokens[$key] = $token;
    }

    public function delete(string $key): void
    {
        unset($this->tokens[$key]);
    }
}

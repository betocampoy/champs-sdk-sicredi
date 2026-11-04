<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Contracts;

use BetoCampoy\Champs\SicrediSdk\Auth\AccessToken;

/**
 * Onde o token fica entre as chamadas. O Sicredi pede para reaproveitar o token
 * até expirar: em PHP, cada request é um processo novo, então produção precisa de
 * um store compartilhado (`Psr6TokenStore`). O conteúdo é segredo.
 */
interface TokenStoreInterface
{
    public function get(string $key): ?AccessToken;

    public function save(string $key, AccessToken $token, int $ttlSeconds): void;

    public function delete(string $key): void;
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Auth;

final class AccessToken
{
    /** Folga para não usar um token que expira durante a própria requisição. */
    private const MARGEM_SEGUNDOS = 30;

    public function __construct(
        #[\SensitiveParameter]
        public readonly string $accessToken,
        #[\SensitiveParameter]
        public readonly string $refreshToken,
        public readonly int $expiresAt,
        public readonly int $refreshExpiresAt,
    ) {}

    /** Os tempos vêm sempre da resposta: variam entre Sandbox e Produção. */
    public static function fromResponse(array $data, int $now): self
    {
        return new self(
            (string) $data['access_token'],
            (string) ($data['refresh_token'] ?? ''),
            $now + (int) ($data['expires_in'] ?? 0),
            $now + (int) ($data['refresh_expires_in'] ?? 0),
        );
    }

    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['accessToken'],
            (string) $data['refreshToken'],
            (int) $data['expiresAt'],
            (int) $data['refreshExpiresAt'],
        );
    }

    /** @return array{accessToken:string, refreshToken:string, expiresAt:int, refreshExpiresAt:int} */
    public function toArray(): array
    {
        return [
            'accessToken' => $this->accessToken,
            'refreshToken' => $this->refreshToken,
            'expiresAt' => $this->expiresAt,
            'refreshExpiresAt' => $this->refreshExpiresAt,
        ];
    }

    public function isValid(int $now): bool
    {
        return $this->expiresAt - self::MARGEM_SEGUNDOS > $now;
    }

    public function canRefresh(int $now): bool
    {
        return $this->refreshToken !== '' && $this->refreshExpiresAt - self::MARGEM_SEGUNDOS > $now;
    }

    public function __debugInfo(): array
    {
        return [
            'accessToken' => '***',
            'refreshToken' => '***',
            'expiresAt' => $this->expiresAt,
            'refreshExpiresAt' => $this->refreshExpiresAt,
        ];
    }
}

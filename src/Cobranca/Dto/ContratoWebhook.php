<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Read;

final class ContratoWebhook
{
    /** @param list<string> $eventos */
    public function __construct(
        public readonly ?string $id,
        public readonly ?string $url,
        public readonly ?string $urlStatus,
        public readonly ?string $contratoStatus,
        public readonly array $eventos,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            Read::string($data, 'idContrato') ?? Read::string($data, 'id'),
            Read::string($data, 'url'),
            Read::string($data, 'urlStatus'),
            Read::string($data, 'contratoStatus'),
            array_values(array_filter(is_array($data['eventos'] ?? null) ? $data['eventos'] : [], 'is_string')),
        );
    }
}

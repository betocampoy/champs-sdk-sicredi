<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Read;

final class WebhookPix
{
    public function __construct(
        public readonly ?string $webhookUrl,
        public readonly ?string $chave,
        public readonly ?string $cnpj,
        public readonly ?string $criacao,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            Read::string($data, 'webhookUrl'),
            Read::string($data, 'chave'),
            Read::string($data, 'cnpj'),
            Read::string($data, 'criacao'),
        );
    }
}

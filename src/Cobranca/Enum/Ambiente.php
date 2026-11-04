<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Enum;

enum Ambiente: string
{
    case SANDBOX = 'sandbox';
    case PRODUCAO = 'producao';

    public function baseUrl(): string
    {
        return match ($this) {
            self::SANDBOX => 'https://api-parceiro.sicredi.com.br/sb',
            self::PRODUCAO => 'https://api-parceiro.sicredi.com.br',
        };
    }
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Read;

final class BoletoLiquidado
{
    public function __construct(
        public readonly string $nossoNumero,
        public readonly ?string $seuNumero,
        public readonly ?string $dataPagamento,
        public readonly ?string $valor,
        public readonly ?string $valorLiquidado,
        public readonly ?string $tipoLiquidacao,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            (string) Read::string($data, 'nossoNumero'),
            Read::string($data, 'seuNumero'),
            Read::string($data, 'dataPagamento'),
            Read::decimal($data, 'valor'),
            Read::decimal($data, 'valorLiquidado'),
            Read::string($data, 'tipoLiquidacao'),
        );
    }
}

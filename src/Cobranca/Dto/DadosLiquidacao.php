<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Read;

final class DadosLiquidacao
{
    public function __construct(
        public readonly ?string $data,
        public readonly ?string $valor,
        public readonly ?string $multa,
        public readonly ?string $abatimento,
        public readonly ?string $juros,
        public readonly ?string $desconto,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            Read::string($data, 'data'),
            Read::decimal($data, 'valor'),
            Read::decimal($data, 'multa'),
            Read::decimal($data, 'abatimento'),
            Read::decimal($data, 'juros'),
            Read::decimal($data, 'desconto'),
        );
    }
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Read;

/** Linha da Francesinha: crédito ou débito financeiro de um boleto. */
final class Movimentacao
{
    public function __construct(
        public readonly ?string $nossoNumero,
        public readonly ?string $seuNumero,
        public readonly ?string $nomePagador,
        public readonly ?string $identPagador,
        public readonly ?string $dataMovimento,
        public readonly ?string $dataLancamento,
        public readonly ?string $valorNominal,
        public readonly ?string $valorMovimento,
        public readonly ?string $tipoMovimento,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            Read::string($data, 'nossoNumero'),
            Read::string($data, 'seuNumero'),
            Read::string($data, 'nomePagador'),
            Read::string($data, 'identPagador'),
            Read::string($data, 'dataMovimento'),
            Read::string($data, 'dataLancamento'),
            Read::decimal($data, 'valorNominal'),
            Read::decimal($data, 'valorMovimento'),
            Read::string($data, 'tipoMovimento'),
        );
    }
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Read;

final class TituloCadastrado
{
    public function __construct(
        public readonly ?string $linhaDigitavel,
        public readonly ?string $codigoBarras,
        public readonly ?string $qrCode,
        public readonly ?string $seuNumero,
        public readonly ?string $idTituloEmpresa,
        public readonly ?string $valorNominal,
        public readonly array $raw,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            Read::string($data, 'linhaDigitavel'),
            Read::string($data, 'codigoBarras'),
            Read::string($data, 'qrCode'),
            Read::string($data, 'seuNumero'),
            Read::string($data, 'idTituloEmpresa'),
            Read::decimal($data, 'valorNominal'),
            $data,
        );
    }
}

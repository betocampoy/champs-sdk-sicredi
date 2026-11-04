<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Read;

final class BoletoCadastrado
{
    public function __construct(
        public readonly string $nossoNumero,
        public readonly string $linhaDigitavel,
        public readonly string $codigoBarras,
        public readonly ?string $txid,
        public readonly ?string $qrCode,
        public readonly ?string $cooperativa,
        public readonly ?string $posto,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            (string) Read::string($data, 'nossoNumero'),
            (string) Read::string($data, 'linhaDigitavel'),
            (string) Read::string($data, 'codigoBarras'),
            Read::string($data, 'txid'),
            Read::string($data, 'qrCode'),
            Read::string($data, 'cooperativa'),
            Read::string($data, 'posto'),
        );
    }

    /** Boleto híbrido sem QR Code indica que a modalidade híbrida não vale para este título. */
    public function temPix(): bool
    {
        return $this->qrCode !== null && $this->qrCode !== '';
    }
}

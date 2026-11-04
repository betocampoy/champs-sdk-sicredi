<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Read;

/**
 * Instrução RECEBIDA pelo Sicredi (HTTP 202), ainda não concluída. O resultado
 * aparece depois na consulta do boleto.
 */
final class ComandoAceito
{
    public function __construct(
        public readonly ?string $transactionId,
        public readonly ?string $nossoNumero,
        public readonly ?string $statusComando,
        public readonly ?string $tipoMensagem,
        public readonly ?string $dataMovimento,
        public readonly ?string $dataHoraRegistro,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            Read::string($data, 'transactionId'),
            Read::string($data, 'nossoNumero'),
            Read::string($data, 'statusComando'),
            Read::string($data, 'tipoMensagem'),
            Read::string($data, 'dataMovimento'),
            Read::string($data, 'dataHoraRegistro'),
        );
    }
}

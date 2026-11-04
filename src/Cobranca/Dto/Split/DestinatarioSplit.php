<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\Split;

use BetoCampoy\Champs\SicrediSdk\Support\Documento;
use BetoCampoy\Champs\SicrediSdk\Support\Valor;

final class DestinatarioSplit
{
    public function __construct(
        public readonly string $codigoBanco,
        public readonly string $codigoAgencia,
        public readonly string $numeroContaCorrente,
        public readonly string $numeroCpfCnpj,
        public readonly string $nomeDestinatario,
        public readonly int $parcelaRateio,
        public readonly float|string $valorPercentualRateio,
        public readonly int $floatSplit = 0,
    ) {
        if (!preg_match('/^\d{3}$/', $codigoBanco) || !preg_match('/^\d{4}$/', $codigoAgencia)) {
            throw new \InvalidArgumentException('Banco deve ter 3 dígitos e agência 4 dígitos.');
        }
        if ($parcelaRateio < 1 || $parcelaRateio > 30) {
            throw new \InvalidArgumentException('Parcela do rateio deve ser de 1 a 30.');
        }
        if ($floatSplit < 0 || $floatSplit > 30) {
            throw new \InvalidArgumentException('Float do split deve ser de 0 a 30.');
        }
        if (mb_strlen($nomeDestinatario) > 40 || strlen($numeroContaCorrente) > 13) {
            throw new \InvalidArgumentException('Nome (máx. 40) ou conta (máx. 13) do destinatário excede o limite.');
        }
    }

    public function toArray(): array
    {
        return [
            'codigoBanco' => $this->codigoBanco,
            'codigoAgencia' => $this->codigoAgencia,
            'numeroContaCorrente' => $this->numeroContaCorrente,
            'numeroCpfCnpj' => Documento::limpar($this->numeroCpfCnpj),
            'nomeDestinatario' => $this->nomeDestinatario,
            'parcelaRateio' => $this->parcelaRateio,
            'valorPercentualRateio' => Valor::paraCobranca($this->valorPercentualRateio, 'Valor do rateio'),
            'floatSplit' => $this->floatSplit,
        ];
    }
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\Split;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\RegraRateio;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoValorRateio;

/** Rateio do crédito do boleto entre até 30 contas. */
final class SplitBoleto
{
    /** @param list<DestinatarioSplit> $destinatarios */
    public function __construct(
        public readonly bool $repasseAutomatico,
        public readonly TipoValorRateio $tipoValorRateio,
        public readonly RegraRateio $regraRateio,
        public readonly array $destinatarios,
    ) {
        if ($destinatarios === [] || count($destinatarios) > 30) {
            throw new \InvalidArgumentException('Split deve ter de 1 a 30 destinatários.');
        }
    }

    public function toArray(): array
    {
        return [
            'repasseAutomaticoSplit' => $this->repasseAutomatico ? 'SIM' : 'NAO',
            'tipoValorRateio' => $this->tipoValorRateio->value,
            'regraRateio' => $this->regraRateio->value,
            'tipoTransferencia' => 'TED',
            'destinatarios' => array_map(static fn (DestinatarioSplit $d) => $d->toArray(), $this->destinatarios),
        ];
    }
}

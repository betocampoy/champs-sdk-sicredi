<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Valor;

/**
 * Multa, juros ou abatimento da cobrança com vencimento. A modalidade é o código
 * do padrão Bacen: multa e abatimento de 1 a 2, juros de 1 a 8.
 */
final class Encargo
{
    public function __construct(
        public readonly int $modalidade,
        public readonly float|string $valorPerc,
    ) {
        if ($modalidade < 1 || $modalidade > 8) {
            throw new \InvalidArgumentException('Modalidade do encargo fora da faixa do Bacen.');
        }
    }

    public function toArray(): array
    {
        return ['modalidade' => $this->modalidade, 'valorPerc' => Valor::paraPix($this->valorPerc, 'Encargo')];
    }
}

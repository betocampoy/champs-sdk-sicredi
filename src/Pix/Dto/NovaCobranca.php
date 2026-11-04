<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Valor;

/** Cobrança imediata (cob). Por padrão o pagador não altera o valor, como o Sicredi recomenda. */
final class NovaCobranca
{
    /** @param array<string,string> $infoAdicionais nome => valor */
    public function __construct(
        public readonly string $chave,
        public readonly float|string $valor,
        public readonly int $expiracaoSegundos = 86400,
        public readonly ?Devedor $devedor = null,
        public readonly ?string $solicitacaoPagador = null,
        public readonly array $infoAdicionais = [],
        public readonly bool $pagadorPodeAlterarValor = false,
    ) {
        Campos::validar($chave, $solicitacaoPagador, $infoAdicionais);
        if ($expiracaoSegundos <= 0) {
            throw new \InvalidArgumentException('Expiração deve ser maior que zero.');
        }
    }

    public function toArray(): array
    {
        return array_filter([
            'calendario' => ['expiracao' => $this->expiracaoSegundos],
            'devedor' => $this->devedor?->toArray(),
            'valor' => [
                'original' => Valor::paraPix($this->valor, 'Valor da cobrança'),
                'modalidadeAlteracao' => $this->pagadorPodeAlterarValor ? 1 : 0,
            ],
            'chave' => $this->chave,
            'solicitacaoPagador' => $this->solicitacaoPagador,
            'infoAdicionais' => Campos::infoAdicionais($this->infoAdicionais),
        ], static fn ($valor) => $valor !== null);
    }
}

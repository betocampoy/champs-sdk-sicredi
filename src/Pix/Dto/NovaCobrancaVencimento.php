<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Valor;

/** Cobrança com vencimento (cobv). O devedor é obrigatório nesta modalidade. */
final class NovaCobrancaVencimento
{
    /**
     * @param array<string,string> $infoAdicionais nome => valor
     * @param array<string,mixed>|null $desconto objeto `valor.desconto` do padrão Bacen, enviado como está
     */
    public function __construct(
        public readonly string $chave,
        public readonly float|string $valor,
        public readonly \DateTimeInterface $dataVencimento,
        public readonly Devedor $devedor,
        public readonly int $validadeAposVencimento = 30,
        public readonly ?Encargo $multa = null,
        public readonly ?Encargo $juros = null,
        public readonly ?Encargo $abatimento = null,
        public readonly ?array $desconto = null,
        public readonly ?string $solicitacaoPagador = null,
        public readonly array $infoAdicionais = [],
    ) {
        Campos::validar($chave, $solicitacaoPagador, $infoAdicionais);
        if ($validadeAposVencimento < 0) {
            throw new \InvalidArgumentException('Validade após o vencimento não pode ser negativa.');
        }
    }

    public function toArray(): array
    {
        return array_filter([
            'calendario' => [
                'dataDeVencimento' => $this->dataVencimento->format('Y-m-d'),
                'validadeAposVencimento' => $this->validadeAposVencimento,
            ],
            'devedor' => $this->devedor->toArray(),
            'valor' => array_filter([
                'original' => Valor::paraPix($this->valor, 'Valor da cobrança'),
                'multa' => $this->multa?->toArray(),
                'juros' => $this->juros?->toArray(),
                'abatimento' => $this->abatimento?->toArray(),
                'desconto' => $this->desconto,
            ], static fn ($valor) => $valor !== null),
            'chave' => $this->chave,
            'solicitacaoPagador' => $this->solicitacaoPagador,
            'infoAdicionais' => Campos::infoAdicionais($this->infoAdicionais),
        ], static fn ($valor) => $valor !== null);
    }
}

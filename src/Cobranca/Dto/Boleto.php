<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\SituacaoBoleto;
use BetoCampoy\Champs\SicrediSdk\Support\Read;

/**
 * Boleto consultado. `$situacao` fica null se o Sicredi devolver um valor novo;
 * o texto original está sempre em `$situacaoOriginal`, e a resposta inteira em `$raw`.
 */
final class Boleto
{
    public function __construct(
        public readonly string $nossoNumero,
        public readonly ?SituacaoBoleto $situacao,
        public readonly ?string $situacaoOriginal,
        public readonly ?string $seuNumero,
        public readonly ?string $idTituloEmpresa,
        public readonly ?string $linhaDigitavel,
        public readonly ?string $codigoBarras,
        public readonly ?string $dataEmissao,
        public readonly ?string $dataVencimento,
        public readonly ?string $valorNominal,
        public readonly ?string $txId,
        public readonly ?string $codigoQrCode,
        public readonly ?DadosLiquidacao $liquidacao,
        public readonly ?string $dataMovimento,
        public readonly ?string $dataPrevisaoPagamento,
        public readonly array $raw,
    ) {}

    public static function fromArray(array $data): self
    {
        $situacao = Read::string($data, 'situacao');

        return new self(
            (string) Read::string($data, 'nossoNumero'),
            $situacao === null ? null : SituacaoBoleto::tryFrom($situacao),
            $situacao,
            Read::string($data, 'seuNumero'),
            Read::string($data, 'idTituloEmpresa'),
            Read::string($data, 'linhaDigitavel'),
            Read::string($data, 'codigoBarras'),
            Read::string($data, 'dataEmissao'),
            Read::string($data, 'dataVencimento'),
            Read::decimal($data, 'valorNominal'),
            Read::string($data, 'txId'),
            Read::string($data, 'codigoQrCode'),
            is_array($data['dadosLiquidacao'] ?? null) ? DadosLiquidacao::fromArray($data['dadosLiquidacao']) : null,
            Read::string($data, 'dataMovimento'),
            Read::string($data, 'dataPrevisaoPagamento'),
            $data,
        );
    }

    public function isLiquidado(): bool
    {
        return $this->situacao?->isLiquidado() ?? false;
    }
}

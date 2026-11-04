<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Dto;

use BetoCampoy\Champs\SicrediSdk\Pix\Enum\StatusCobranca;
use BetoCampoy\Champs\SicrediSdk\Support\Read;

/**
 * Cobrança imediata ou com vencimento. A API não gera a imagem do QR Code: use
 * `$pixCopiaECola` como entrada do gerador de imagem da aplicação.
 */
final class Cobranca
{
    /** @param list<PixRecebido> $pix recebimentos, quando a cobrança foi paga */
    public function __construct(
        public readonly string $txid,
        public readonly ?StatusCobranca $status,
        public readonly ?string $statusOriginal,
        public readonly ?int $revisao,
        public readonly ?string $valorOriginal,
        public readonly ?string $chave,
        public readonly ?string $pixCopiaECola,
        public readonly ?string $location,
        public readonly ?string $criacao,
        public readonly ?int $expiracao,
        public readonly ?string $dataDeVencimento,
        public readonly ?int $validadeAposVencimento,
        public readonly array $pix,
        public readonly array $raw,
    ) {}

    public static function fromArray(array $data): self
    {
        $status = Read::string($data, 'status');
        $calendario = is_array($data['calendario'] ?? null) ? $data['calendario'] : [];
        $valor = is_array($data['valor'] ?? null) ? $data['valor'] : [];
        $loc = is_array($data['loc'] ?? null) ? $data['loc'] : [];

        return new self(
            (string) Read::string($data, 'txid'),
            $status === null ? null : StatusCobranca::tryFrom($status),
            $status,
            Read::int($data, 'revisao'),
            Read::decimal($valor, 'original'),
            Read::string($data, 'chave'),
            Read::string($data, 'pixCopiaECola'),
            Read::string($data, 'location') ?? Read::string($loc, 'location'),
            Read::string($calendario, 'criacao'),
            Read::int($calendario, 'expiracao'),
            Read::string($calendario, 'dataDeVencimento'),
            Read::int($calendario, 'validadeAposVencimento'),
            array_values(array_map(
                static fn (array $item) => PixRecebido::fromArray($item),
                array_filter(is_array($data['pix'] ?? null) ? $data['pix'] : [], 'is_array'),
            )),
            $data,
        );
    }

    public function isPaga(): bool
    {
        return $this->status === StatusCobranca::CONCLUIDA;
    }
}

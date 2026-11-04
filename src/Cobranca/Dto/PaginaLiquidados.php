<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

final class PaginaLiquidados
{
    /** @param list<BoletoLiquidado> $itens */
    public function __construct(
        public readonly array $itens,
        public readonly bool $temProxima,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            array_values(array_map(
                static fn (array $item) => BoletoLiquidado::fromArray($item),
                array_filter(is_array($data['items'] ?? null) ? $data['items'] : [], 'is_array'),
            )),
            (bool) ($data['hasNext'] ?? false),
        );
    }
}

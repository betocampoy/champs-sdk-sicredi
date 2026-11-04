<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Read;

final class PaginaMovimentacoes
{
    /** @param list<Movimentacao> $itens */
    public function __construct(
        public readonly array $itens,
        public readonly int $pagina,
        public readonly int $totalPaginas,
        public readonly int $total,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            array_values(array_map(
                static fn (array $item) => Movimentacao::fromArray($item),
                array_filter(is_array($data['resultado'] ?? null) ? $data['resultado'] : [], 'is_array'),
            )),
            Read::int($data, 'pagina') ?? 0,
            Read::int($data, 'totalPaginas') ?? 0,
            Read::int($data, 'total') ?? 0,
        );
    }

    public function temProxima(): bool
    {
        return $this->pagina + 1 < $this->totalPaginas;
    }
}

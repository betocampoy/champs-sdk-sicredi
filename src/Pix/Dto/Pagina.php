<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Read;

/**
 * Página de resultados da API Pix.
 *
 * @template T
 */
final class Pagina
{
    /** @param list<T> $itens */
    public function __construct(
        public readonly array $itens,
        public readonly int $paginaAtual,
        public readonly int $quantidadeDePaginas,
        public readonly int $quantidadeTotalDeItens,
    ) {}

    /**
     * @template I
     * @param callable(array): I $mapear
     * @return self<I>
     */
    public static function fromArray(array $data, string $campo, callable $mapear): self
    {
        $parametros = is_array($data['parametros'] ?? null) ? $data['parametros'] : [];
        $paginacao = is_array($parametros['paginacao'] ?? null) ? $parametros['paginacao'] : [];

        return new self(
            array_values(array_map($mapear, array_filter(is_array($data[$campo] ?? null) ? $data[$campo] : [], 'is_array'))),
            Read::int($paginacao, 'paginaAtual') ?? 0,
            Read::int($paginacao, 'quantidadeDePaginas') ?? 1,
            Read::int($paginacao, 'quantidadeTotalDeItens') ?? 0,
        );
    }

    public function temProxima(): bool
    {
        return $this->paginaAtual + 1 < $this->quantidadeDePaginas;
    }
}

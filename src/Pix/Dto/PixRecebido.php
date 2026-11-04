<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Dto;

use BetoCampoy\Champs\SicrediSdk\Pix\Enum\StatusDevolucao;
use BetoCampoy\Champs\SicrediSdk\Support\Read;

/** Um Pix recebido. `endToEndId` é a referência única para baixa idempotente. */
final class PixRecebido
{
    /** @param list<Devolucao> $devolucoes */
    public function __construct(
        public readonly string $endToEndId,
        public readonly ?string $txid,
        public readonly string $valor,
        public readonly ?string $chave,
        public readonly ?string $horario,
        public readonly ?string $infoPagador,
        public readonly array $devolucoes,
        public readonly array $raw,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            (string) Read::string($data, 'endToEndId'),
            Read::string($data, 'txid'),
            (string) Read::decimal($data, 'valor'),
            Read::string($data, 'chave'),
            Read::string($data, 'horario'),
            Read::string($data, 'infoPagador'),
            array_values(array_map(
                static fn (array $item) => Devolucao::fromArray($item),
                array_filter(is_array($data['devolucoes'] ?? null) ? $data['devolucoes'] : [], 'is_array'),
            )),
            $data,
        );
    }

    /** Soma, em string com 2 casas, das devoluções já concluídas. */
    public function valorDevolvido(): string
    {
        $centavos = 0;
        foreach ($this->devolucoes as $devolucao) {
            if ($devolucao->status === StatusDevolucao::DEVOLVIDO && $devolucao->valor !== null) {
                $centavos += (int) round((float) $devolucao->valor * 100);
            }
        }

        return number_format($centavos / 100, 2, '.', '');
    }
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Dto;

use BetoCampoy\Champs\SicrediSdk\Pix\Enum\StatusDevolucao;
use BetoCampoy\Champs\SicrediSdk\Support\Read;

final class Devolucao
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $rtrId,
        public readonly ?string $valor,
        public readonly ?string $natureza,
        public readonly ?StatusDevolucao $status,
        public readonly ?string $statusOriginal,
        public readonly ?string $motivo,
        public readonly ?string $solicitadaEm,
        public readonly ?string $liquidadaEm,
    ) {}

    public static function fromArray(array $data): self
    {
        $status = Read::string($data, 'status');
        $horario = is_array($data['horario'] ?? null) ? $data['horario'] : [];

        return new self(
            (string) Read::string($data, 'id'),
            Read::string($data, 'rtrId'),
            Read::decimal($data, 'valor'),
            Read::string($data, 'natureza'),
            $status === null ? null : StatusDevolucao::tryFrom($status),
            $status,
            Read::string($data, 'motivo'),
            Read::string($horario, 'solicitacao'),
            Read::string($horario, 'liquidacao'),
        );
    }
}

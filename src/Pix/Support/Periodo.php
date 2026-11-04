<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Support;

/** As consultas Pix usam UTC, e a conciliação costuma ser pelo dia de Brasília. */
final class Periodo
{
    public function __construct(
        public readonly \DateTimeImmutable $inicio,
        public readonly \DateTimeImmutable $fim,
    ) {
        if ($fim < $inicio) {
            throw new \InvalidArgumentException('O fim do período não pode ser anterior ao início.');
        }
    }

    /** Um dia em Brasília: das 03:00:00Z até as 02:59:59Z do dia seguinte. */
    public static function diaEmBrasilia(\DateTimeInterface $dia): self
    {
        $fuso = new \DateTimeZone('America/Sao_Paulo');
        $inicio = new \DateTimeImmutable($dia->format('Y-m-d') . ' 00:00:00', $fuso);

        return new self($inicio, $inicio->modify('+1 day -1 second'));
    }

    public static function formatar(\DateTimeInterface $data): string
    {
        return \DateTimeImmutable::createFromInterface($data)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s\Z');
    }
}

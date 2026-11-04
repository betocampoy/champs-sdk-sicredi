<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Enum;

/** Naturezas que o recebedor pode solicitar. As de MED só aparecem nas respostas. */
enum NaturezaDevolucao: string
{
    case ORIGINAL = 'ORIGINAL';
    case RETIRADA = 'RETIRADA';
}

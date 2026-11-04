<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Enum;

enum FiltroMovimento: string
{
    case CREDITO = 'CREDITO';
    case DEBITO = 'DEBITO';
    case AMBOS = 'AMBOS';
}

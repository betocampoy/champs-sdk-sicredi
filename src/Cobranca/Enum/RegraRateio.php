<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Enum;

enum RegraRateio: string
{
    case VALOR_COBRADO = 'VALOR_COBRADO';
    case VALOR_REGISTRO = 'VALOR_REGISTRO';
    case MENOR_VALOR = 'MENOR_VALOR';
}

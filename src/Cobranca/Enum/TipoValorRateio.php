<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Enum;

enum TipoValorRateio: string
{
    case PERCENTUAL = 'PERCENTUAL';
    case VALOR = 'VALOR';
}

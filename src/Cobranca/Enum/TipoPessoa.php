<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Enum;

enum TipoPessoa: string
{
    case FISICA = 'PESSOA_FISICA';
    case JURIDICA = 'PESSOA_JURIDICA';
}

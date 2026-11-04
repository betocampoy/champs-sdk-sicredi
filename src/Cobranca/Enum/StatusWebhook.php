<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Enum;

enum StatusWebhook: string
{
    case ATIVO = 'ATIVO';
    case INATIVO = 'INATIVO';
    case BLOQUEADO = 'BLOQUEADO';
}

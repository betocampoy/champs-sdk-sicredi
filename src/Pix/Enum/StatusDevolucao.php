<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Enum;

enum StatusDevolucao: string
{
    case EM_PROCESSAMENTO = 'EM_PROCESSAMENTO';
    case DEVOLVIDO = 'DEVOLVIDO';
    case NAO_REALIZADO = 'NAO_REALIZADO';
}

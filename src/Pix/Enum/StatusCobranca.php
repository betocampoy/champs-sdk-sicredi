<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Enum;

enum StatusCobranca: string
{
    case ATIVA = 'ATIVA';
    case CONCLUIDA = 'CONCLUIDA';
    case REMOVIDA_PELO_USUARIO_RECEBEDOR = 'REMOVIDA_PELO_USUARIO_RECEBEDOR';
    case REMOVIDA_PELO_PSP = 'REMOVIDA_PELO_PSP';
}

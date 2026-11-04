<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Enum;

/**
 * Como desconto, juros e multa são expressos. Os valores seguem o OpenAPI
 * oficial v3.9.1. Clientes da comunidade enviam `VALOR`/`PERCENTUAL`: confira
 * no sandbox antes do primeiro uso real (ver "Pontos a validar" no README).
 */
enum TipoValor: string
{
    case VALOR = 'A - VALOR';
    case PERCENTUAL = 'B - PERCENTUAL';
}

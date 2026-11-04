<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Enum;

enum TipoCobranca: string
{
    /** Linha digitável e código de barras. */
    case NORMAL = 'NORMAL';
    /** Boleto com QR Code Pix. Exige a modalidade híbrida habilitada no Portal PJ. */
    case HIBRIDO = 'HIBRIDO';
}

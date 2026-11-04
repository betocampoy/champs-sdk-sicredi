<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Exceptions;

/** HTTP 403: no Pix, certificado mTLS incompatível ou privilégios insuficientes. */
class ForbiddenException extends ApiException
{
}

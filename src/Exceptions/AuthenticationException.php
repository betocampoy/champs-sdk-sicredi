<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Exceptions;

/** HTTP 401: token, x-api-key, cooperativa ou beneficiário inválido ou divergente. */
class AuthenticationException extends ApiException
{
}

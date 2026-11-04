<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Exceptions;

/** HTTP 429: limite de requisições por segundo excedido. */
class RateLimitException extends ApiException
{
}

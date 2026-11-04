<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Exceptions;

/** HTTP 422: regra de negócio não atendida (ex.: título já liquidado ou baixado). */
class BusinessRuleException extends ApiException
{
}

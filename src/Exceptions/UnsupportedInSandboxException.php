<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Exceptions;

/** A operação só existe em Produção (webhook e consulta v2). */
class UnsupportedInSandboxException extends SicrediException
{
}

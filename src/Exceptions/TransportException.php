<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Exceptions;

/**
 * Não foi possível falar com o Sicredi (rede, timeout, DNS). Em um cadastro de
 * boleto, o título pode ter sido registrado mesmo assim: confira com
 * `buscarTitulos()` antes de reenviar.
 */
class TransportException extends SicrediException
{
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Support;

/** Compara em tempo constante o segredo recebido no webhook com o esperado. */
final class WebhookToken
{
    private function __construct() {}

    public static function confere(#[\SensitiveParameter] string $esperado, #[\SensitiveParameter] ?string $recebido): bool
    {
        return $esperado !== '' && $recebido !== null && hash_equals($esperado, $recebido);
    }
}

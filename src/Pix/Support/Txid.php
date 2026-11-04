<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Support;

/** Identificador da cobrança: alfanumérico, de 26 a 35 caracteres, único por CNPJ recebedor. */
final class Txid
{
    private function __construct() {}

    public static function gerar(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function validar(string $txid): string
    {
        if (!preg_match('/^[a-zA-Z0-9]{26,35}$/', $txid)) {
            throw new \InvalidArgumentException('txid deve ser alfanumérico, com 26 a 35 caracteres.');
        }

        return $txid;
    }
}

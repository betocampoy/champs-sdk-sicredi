<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Support;

/** CPF ou CNPJ. Mantém letras: a API Pix já aceita CNPJ alfanumérico (`^[0-9A-Z]{14}$`). */
final class Documento
{
    private function __construct() {}

    public static function limpar(string $documento): string
    {
        return preg_replace('/[^0-9A-Z]/', '', strtoupper($documento)) ?? '';
    }

    public static function isCpf(string $documentoLimpo): bool
    {
        return (bool) preg_match('/^\d{11}$/', $documentoLimpo);
    }

    public static function isCnpj(string $documentoLimpo): bool
    {
        return (bool) preg_match('/^[0-9A-Z]{14}$/', $documentoLimpo);
    }
}

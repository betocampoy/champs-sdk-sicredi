<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Support;

/** Leitura tolerante das respostas: campo ausente ou de tipo inesperado vira null. */
final class Read
{
    private function __construct() {}

    public static function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : null;
    }

    public static function int(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /** Dinheiro em string com 2 casas ("99.90"), para comparar sem erro de arredondamento. */
    public static function decimal(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? number_format((float) $value, 2, '.', '') : null;
    }
}

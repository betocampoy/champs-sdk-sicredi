<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Support;

/** Conversão de dinheiro: entra decimal da aplicação (ex.: "99.90"), sai no formato de cada API. */
final class Valor
{
    private function __construct() {}

    /** API de Cobrança: número JSON com 2 casas. */
    public static function paraCobranca(float|string $valor, string $campo): float
    {
        return round(self::validado($valor, $campo), 2);
    }

    /** API Pix: string `\d{1,10}\.\d{2}`. */
    public static function paraPix(float|string $valor, string $campo): string
    {
        $texto = number_format(self::validado($valor, $campo), 2, '.', '');
        if (strlen($texto) > 13) {
            throw new \InvalidArgumentException(sprintf('%s excede o limite da API Pix.', $campo));
        }

        return $texto;
    }

    private static function validado(float|string $valor, string $campo): float
    {
        if (is_string($valor) && !is_numeric($valor)) {
            throw new \InvalidArgumentException(sprintf('%s deve ser numérico, com ponto decimal: "%s".', $campo, $valor));
        }
        if ((float) $valor < 0) {
            throw new \InvalidArgumentException(sprintf('%s não pode ser negativo.', $campo));
        }

        return (float) $valor;
    }
}

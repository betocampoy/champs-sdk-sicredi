<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Support;

/**
 * Nosso Número `AABnnnnnD`: ano, byte, sequencial e dígito verificador (módulo 11).
 * Só é necessário quando a aplicação quer controlar o número: se omitido no
 * cadastro, o Sicredi gera sozinho.
 */
final class NossoNumero
{
    private function __construct() {}

    /** @param int $byte de 2 a 9 (o byte 1 fica para os números gerados pelo Sicredi) */
    public static function gerar(
        string $cooperativa,
        string $posto,
        string $codigoBeneficiario,
        int $ano,
        int $byte,
        int $sequencial,
    ): string {
        if ($byte < 2 || $byte > 9) {
            throw new \InvalidArgumentException('Byte do Nosso Número deve ser de 2 a 9.');
        }
        if ($sequencial < 0 || $sequencial > 99999) {
            throw new \InvalidArgumentException('Sequencial do Nosso Número deve ser de 0 a 99999.');
        }

        $base = sprintf('%02d%d%05d', $ano % 100, $byte, $sequencial);

        return $base . self::digito($cooperativa, $posto, $codigoBeneficiario, $base);
    }

    public static function isValido(string $nossoNumero, string $cooperativa, string $posto, string $codigoBeneficiario): bool
    {
        if (!preg_match('/^\d{9}$/', $nossoNumero)) {
            return false;
        }

        return $nossoNumero[8] === self::digito($cooperativa, $posto, $codigoBeneficiario, substr($nossoNumero, 0, 8));
    }

    private static function digito(string $cooperativa, string $posto, string $codigoBeneficiario, string $base): string
    {
        // Posto alfanumérico entra como 00 no cálculo.
        $posto = ctype_digit($posto) ? $posto : '00';

        $soma = 0;
        $peso = 2;
        foreach (array_reverse(str_split($cooperativa . $posto . $codigoBeneficiario . $base)) as $digito) {
            $soma += (int) $digito * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }

        $resultado = 11 - ($soma % 11);

        return $resultado >= 10 ? '0' : (string) $resultado;
    }
}

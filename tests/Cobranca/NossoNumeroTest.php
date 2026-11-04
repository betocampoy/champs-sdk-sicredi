<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Tests\Cobranca;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Support\NossoNumero;
use PHPUnit\Framework\TestCase;

final class NossoNumeroTest extends TestCase
{
    /**
     * Exemplo da própria doc do Sicredi: o código de barras 7489188640000009990 1 1
     * 251006142 0512 03 15335 1 0 3 traz nosso número, cooperativa, posto e beneficiário.
     */
    public function testDigitoConfereComBoletoDeExemploDoSicredi(): void
    {
        self::assertTrue(NossoNumero::isValido('251006142', '0512', '03', '15335'));
        self::assertFalse(NossoNumero::isValido('251006143', '0512', '03', '15335'));
    }

    public function testGeraComPesosCiclicosDeDoisANove(): void
    {
        // Soma 289 da base 6789 03 12345 25 2 00002; 289 % 11 = 3; DV = 8.
        self::assertSame('252000028', NossoNumero::gerar('6789', '03', '12345', 2025, 2, 2));
    }

    public function testRestoQueDaDezOuOnzeViraZero(): void
    {
        // Soma 287 da base 6789 03 12345 25 2 00001; 287 % 11 = 1; 11 - 1 = 10; DV = 0.
        self::assertSame('252000010', NossoNumero::gerar('6789', '03', '12345', 25, 2, 1));
    }

    public function testPostoAlfanumericoEntraComoZeroZero(): void
    {
        self::assertSame(
            NossoNumero::gerar('6789', '00', '12345', 26, 2, 7),
            NossoNumero::gerar('6789', 'AB', '12345', 26, 2, 7),
        );
    }

    public function testRecusaByteESequencialForaDaFaixa(): void
    {
        foreach ([[1, 1], [10, 1], [2, -1], [2, 100000]] as [$byte, $sequencial]) {
            try {
                NossoNumero::gerar('6789', '03', '12345', 26, $byte, $sequencial);
                self::fail('Deveria recusar.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}

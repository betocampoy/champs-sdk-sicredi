<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Tests\Cobranca;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\NovoBoleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\Pagador;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\EspecieDocumento;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\PeriodoJuros;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoCobranca;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoPessoa;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoValor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NovoBoletoTest extends TestCase
{
    private static function boleto(mixed ...$extras): NovoBoleto
    {
        return new NovoBoleto(...array_merge([
            'tipoCobranca' => TipoCobranca::HIBRIDO,
            'especieDocumento' => EspecieDocumento::DUPLICATA_SERVICO_INDICACAO,
            'dataVencimento' => new \DateTimeImmutable('2026-12-10'),
            'valor' => '99.90',
            'seuNumero' => 'F001',
            'pagador' => new Pagador(TipoPessoa::JURIDICA, '12.345.678/0001-95', 'EMPRESA EXEMPLO'),
        ], $extras));
    }

    public function testHibridoComDataDeCarenciaEhRecusadoPorqueSicrediTiraOQrCodeSemAvisar(): void
    {
        $this->expectExceptionMessage('sem QR Code');

        self::boleto(tipoJuros: TipoValor::VALOR, juros: '1.00', dataInicioJuros: new \DateTimeImmutable('2026-12-11'));
    }

    public function testHibridoComMultaSemDataInicioContinuaValido(): void
    {
        $corpo = self::boleto(tipoMulta: TipoValor::PERCENTUAL, multa: '2')->toArray('12345');

        self::assertSame('HIBRIDO', $corpo['tipoCobranca']);
        self::assertSame('B - PERCENTUAL', $corpo['tipoMulta']);
        self::assertSame(2.0, $corpo['multa']);
        self::assertArrayNotHasKey('dataInicioMulta', $corpo);
    }

    public function testNormalAceitaDataDeCarencia(): void
    {
        $corpo = self::boleto(
            tipoCobranca: TipoCobranca::NORMAL,
            tipoJuros: TipoValor::PERCENTUAL,
            periodoJuros: PeriodoJuros::MENSAL,
            juros: '1.5',
            dataInicioJuros: new \DateTimeImmutable('2026-12-11'),
        )->toArray('12345');

        self::assertSame('2026-12-11', $corpo['dataInicioJuros']);
        self::assertSame('MENSAL', $corpo['tipoJurosPercentual']);
    }

    public function testDescontosEscalonadosViramCamposNumerados(): void
    {
        $corpo = self::boleto(
            tipoDesconto: TipoValor::VALOR,
            valoresDesconto: ['10', '5.5'],
            datasDesconto: [new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-05')],
        )->toArray('12345');

        self::assertSame(10.0, $corpo['valorDesconto1']);
        self::assertSame('2026-12-01', $corpo['dataDesconto1']);
        self::assertSame(5.5, $corpo['valorDesconto2']);
        self::assertSame('2026-12-05', $corpo['dataDesconto2']);
        self::assertArrayNotHasKey('valorDesconto3', $corpo);
    }

    public function testValorEmTextoViraNumeroComDuasCasas(): void
    {
        self::assertSame(99.9, self::boleto(valor: '99.90')->toArray('12345')['valor']);
        self::assertSame(0.3, self::boleto(valor: 0.1 + 0.2)->toArray('12345')['valor']);
    }

    /** @return iterable<string, array{array<string,mixed>}> */
    public static function regrasRecusadas(): iterable
    {
        $data = new \DateTimeImmutable('2026-12-01');
        yield 'seuNumero longo' => [['seuNumero' => '12345678901']];
        yield 'seuNumero vazio' => [['seuNumero' => '']];
        yield 'idTituloEmpresa longo' => [['idTituloEmpresa' => str_repeat('x', 26)]];
        yield 'nossoNumero curto' => [['nossoNumero' => '123']];
        yield 'juros percentual sem período' => [['tipoJuros' => TipoValor::PERCENTUAL, 'juros' => '1']];
        yield 'juros sem tipo' => [['juros' => '1']];
        yield 'multa sem tipo' => [['multa' => '1']];
        yield 'protesto e negativação' => [['diasProtestoAuto' => 5, 'diasNegativacaoAuto' => 5]];
        yield 'protesto fora da faixa' => [['diasProtestoAuto' => 2]];
        yield 'protesto sem endereço' => [['diasProtestoAuto' => 5]];
        yield 'antecipado e escalonado' => [['tipoDesconto' => TipoValor::VALOR, 'descontoAntecipado' => '1', 'valoresDesconto' => ['1'], 'datasDesconto' => [$data]]];
        yield 'desconto sem data' => [['tipoDesconto' => TipoValor::VALOR, 'valoresDesconto' => ['1']]];
        yield 'desconto sem tipo' => [['valoresDesconto' => ['1'], 'datasDesconto' => [$data]]];
        yield 'muitos informativos' => [['informativos' => ['1', '2', '3', '4', '5', '6']]];
        yield 'mensagem longa' => [['mensagens' => [str_repeat('x', 81)]]];
    }

    /** @param array<string,mixed> $extras */
    #[DataProvider('regrasRecusadas')]
    public function testRecusaOQueOContratoNaoPermite(array $extras): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::boleto(...$extras);
    }

    public function testValorInvalidoOuNegativoEhRecusadoAoMontarOCorpo(): void
    {
        foreach (['12,50', '-1'] as $valor) {
            try {
                self::boleto(valor: $valor)->toArray('12345');
                self::fail('Deveria recusar ' . $valor);
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('Valor do boleto', $e->getMessage());
            }
        }
    }

    public function testPagadorLimpaDocumentoECepEValidaLimites(): void
    {
        $pagador = new Pagador(TipoPessoa::JURIDICA, '12.ABC.345/01DE-35', 'EMPRESA', 'RUA A', 'PORTO ALEGRE', 'RS', '91250-000');
        self::assertSame('12ABC34501DE35', $pagador->documento);
        self::assertSame('91250000', $pagador->cep);
        self::assertTrue($pagador->temEnderecoCompleto());

        $this->expectException(\InvalidArgumentException::class);
        new Pagador(TipoPessoa::JURIDICA, '12345678000195', str_repeat('x', 41));
    }
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Tests\Testing;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\NovoBoleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\Pagador;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\EspecieDocumento;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\SituacaoBoleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoCobranca;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoPessoa;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Webhook\EventoCobranca;
use BetoCampoy\Champs\SicrediSdk\Exceptions\BusinessRuleException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ValidationException;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\NovaCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\Enum\StatusCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Periodo;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Txid;
use BetoCampoy\Champs\SicrediSdk\Pix\Webhook\NotificacaoPix;
use BetoCampoy\Champs\SicrediSdk\Testing\FakeSicrediCobranca;
use BetoCampoy\Champs\SicrediSdk\Testing\FakeSicrediPix;
use PHPUnit\Framework\TestCase;

final class FakesTest extends TestCase
{
    private function boleto(TipoCobranca $tipo = TipoCobranca::HIBRIDO): NovoBoleto
    {
        return new NovoBoleto($tipo, EspecieDocumento::RECIBO, new \DateTimeImmutable('2026-12-10'), '50.00', 'F1', new Pagador(TipoPessoa::FISICA, '12345678909', 'JOAO'));
    }

    public function testCicloDoBoletoAteALiquidacao(): void
    {
        $fake = new FakeSicrediCobranca();
        $cadastrado = $fake->cadastrarBoleto($this->boleto());

        self::assertTrue($cadastrado->temPix());
        self::assertSame(SituacaoBoleto::EM_CARTEIRA_PIX, $fake->consultarBoleto($cadastrado->nossoNumero)->situacao);
        self::assertCount(1, $fake->buscarTitulos(seuNumero: 'F1'));

        $dia = new \DateTimeImmutable('2026-11-03');
        $fake->simularLiquidacao($cadastrado->nossoNumero, data: $dia);

        self::assertTrue($fake->consultarBoleto($cadastrado->nossoNumero)->isLiquidado());
        self::assertSame('50.00', $fake->liquidadosDoDia($dia)->itens[0]->valorLiquidado);
        self::assertSame($cadastrado->nossoNumero, EventoCobranca::fromJson($fake->eventoWebhook($cadastrado->nossoNumero))->nossoNumero);
    }

    public function testBoletoLiquidadoRecusaComandoComoOBanco(): void
    {
        $fake = new FakeSicrediCobranca();
        $nossoNumero = $fake->cadastrarBoleto($this->boleto())->nossoNumero;
        $fake->simularLiquidacao($nossoNumero);

        $this->expectException(BusinessRuleException::class);
        $fake->baixarBoleto($nossoNumero);
    }

    public function testComandoFicaRegistradoEAlteraOBoleto(): void
    {
        $fake = new FakeSicrediCobranca();
        $nossoNumero = $fake->cadastrarBoleto($this->boleto(TipoCobranca::NORMAL))->nossoNumero;

        $fake->alterarVencimento($nossoNumero, new \DateTimeImmutable('2027-01-05'));
        $fake->baixarBoleto($nossoNumero);

        self::assertSame(['DATA_VENCIMENTO', 'BAIXA'], array_column($fake->comandos, 'comando'));
        self::assertSame('2027-01-05', $fake->consultarBoleto($nossoNumero)->dataVencimento);
        self::assertSame(SituacaoBoleto::BAIXADO_POR_SOLICITACAO, $fake->consultarBoleto($nossoNumero)->situacao);
    }

    public function testCicloDoPixAteAConciliacao(): void
    {
        $fake = new FakeSicrediPix();
        $txid = Txid::gerar();
        $cobranca = $fake->criarCobranca(new NovaCobranca('chave', '110.00'), $txid);
        self::assertSame(StatusCobranca::ATIVA, $cobranca->status);

        $horario = new \DateTimeImmutable('2026-11-03T10:00:00-03:00');
        $notificacao = NotificacaoPix::fromJson($fake->simularPagamento($txid, horario: $horario));
        $recebido = $notificacao->pix[0];

        self::assertSame($txid, $recebido->txid);
        self::assertTrue($fake->consultarCobranca($txid)->isPaga());
        self::assertSame('110.00', $fake->consultarPix($recebido->endToEndId)->valor);

        $pagina = $fake->listarPix(Periodo::diaEmBrasilia(new \DateTimeImmutable('2026-11-03')), txIdPresente: true);
        self::assertCount(1, $pagina->itens);
        self::assertCount(0, $fake->listarPix(Periodo::diaEmBrasilia(new \DateTimeImmutable('2026-11-04')))->itens);
    }

    public function testDevolucaoNaoUltrapassaOValorRecebido(): void
    {
        $fake = new FakeSicrediPix();
        $e2e = $fake->simularPixRecebido('10.00')['endToEndId'];

        $fake->solicitarDevolucao($e2e, 'D1', '6.00');
        self::assertSame('6.00', $fake->consultarPix($e2e)->valorDevolvido());
        self::assertSame('D1', $fake->consultarDevolucao($e2e, 'D1')->id);

        $this->expectException(ValidationException::class);
        $fake->solicitarDevolucao($e2e, 'D2', '4.01');
    }

    public function testPixSemTxidNaoApareceComoTxidPresente(): void
    {
        $fake = new FakeSicrediPix();
        $horario = new \DateTimeImmutable('2026-11-03T12:00:00Z');
        $fake->simularPixRecebido('5.00', horario: $horario);
        $periodo = Periodo::diaEmBrasilia(new \DateTimeImmutable('2026-11-03'));

        self::assertCount(0, $fake->listarPix($periodo, txIdPresente: true)->itens);
        self::assertCount(1, $fake->listarPix($periodo, txIdPresente: false)->itens);
    }
}

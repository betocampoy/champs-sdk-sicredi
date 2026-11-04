<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Tests;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Webhook\EventoCobranca;
use BetoCampoy\Champs\SicrediSdk\Exceptions\InvalidWebhookException;
use BetoCampoy\Champs\SicrediSdk\Pix\Webhook\NotificacaoPix;
use BetoCampoy\Champs\SicrediSdk\Support\WebhookToken;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    public function testEventoCobrancaExigeSoONossoNumeroEPreservaOCorpo(): void
    {
        $evento = EventoCobranca::fromJson('{"nossoNumero":"251006142","movimento":"LIQUIDACAO_PIX","campoNovo":1}');

        self::assertSame('251006142', $evento->nossoNumero);
        self::assertSame('LIQUIDACAO_PIX', $evento->movimento);
        self::assertFalse($evento->isEstorno());
        self::assertSame(1, $evento->raw['campoNovo']);
    }

    public function testEventoCobrancaAceitaNossoNumeroNumericoEIdentificaEstorno(): void
    {
        $evento = EventoCobranca::fromJson('{"nossoNumero":51006142,"movimento":"ESTORNO_LIQUIDACAO_REDE"}');

        self::assertSame('051006142', $evento->nossoNumero);
        self::assertTrue($evento->isEstorno());
    }

    public function testEventoCobrancaInvalido(): void
    {
        foreach (['nao json', '{}', '{"nossoNumero":"abc"}'] as $corpo) {
            try {
                EventoCobranca::fromJson($corpo);
                self::fail('Deveria recusar: ' . $corpo);
            } catch (InvalidWebhookException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testNotificacaoPixTrazOsRecebimentos(): void
    {
        $notificacao = NotificacaoPix::fromJson((string) json_encode(['pix' => [
            ['endToEndId' => 'E1', 'txid' => 'abc', 'valor' => '110.00', 'horario' => '2026-11-03T10:00:00Z'],
            ['endToEndId' => 'E2', 'valor' => '5.00', 'devolucoes' => [['id' => 'D1', 'valor' => '5.00', 'status' => 'DEVOLVIDO']]],
        ]]));

        self::assertCount(2, $notificacao->pix);
        self::assertSame('abc', $notificacao->pix[0]->txid);
        self::assertSame('5.00', $notificacao->pix[1]->valorDevolvido());
    }

    public function testNotificacaoPixInvalida(): void
    {
        foreach (['nao json', '{}', '{"pix":[{"valor":"1.00"}]}'] as $corpo) {
            try {
                NotificacaoPix::fromJson($corpo);
                self::fail('Deveria recusar: ' . $corpo);
            } catch (InvalidWebhookException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testConfereTokenDoWebhook(): void
    {
        self::assertTrue(WebhookToken::confere('segredo', 'segredo'));
        self::assertFalse(WebhookToken::confere('segredo', 'outro'));
        self::assertFalse(WebhookToken::confere('segredo', null));
        self::assertFalse(WebhookToken::confere('', ''), 'Sem segredo configurado, nada confere.');
    }
}

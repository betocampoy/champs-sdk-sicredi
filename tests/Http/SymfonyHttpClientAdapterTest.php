<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Tests\Http;

use BetoCampoy\Champs\SicrediSdk\Exceptions\TransportException;
use BetoCampoy\Champs\SicrediSdk\Http\SymfonyHttpClientAdapter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SymfonyHttpClientAdapterTest extends TestCase
{
    public function testFormViraCorpoUrlEncoded(): void
    {
        $recebido = [];
        $adapter = new SymfonyHttpClientAdapter(new MockHttpClient(function (string $method, string $url, array $options) use (&$recebido) {
            $recebido = $options;

            return new MockResponse('{"ok":true}', ['http_code' => 200]);
        }));

        $resposta = $adapter->request('POST', 'https://api.test/token', [
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded', 'context' => 'COBRANCA'],
            'form' => ['grant_type' => 'password', 'scope' => 'cob.write cob.read'],
        ]);

        self::assertSame('grant_type=password&scope=cob.write+cob.read', $recebido['body']);
        self::assertSame(200, $resposta['status']);
        self::assertSame('{"ok":true}', $resposta['body']);
    }

    public function testMtlsChegaNasOpcoesDoCliente(): void
    {
        $recebido = [];
        $adapter = new SymfonyHttpClientAdapter(new MockHttpClient(function (string $method, string $url, array $options) use (&$recebido) {
            $recebido = $options;

            return new MockResponse('{}', ['http_code' => 200]);
        }));

        $adapter->request('GET', 'https://api.test/cob', [
            'mtls' => ['cert' => '/c.pem', 'key' => '/k.pem', 'passphrase' => 'senha', 'caFile' => '/ca.pem'],
        ]);

        self::assertSame('/c.pem', $recebido['local_cert']);
        self::assertSame('/k.pem', $recebido['local_pk']);
        self::assertSame('senha', $recebido['passphrase']);
        self::assertSame('/ca.pem', $recebido['cafile']);
    }

    /** O firewall do Sicredi bloqueia o User-Agent padrão do Symfony com um 403 que parece erro de mTLS. */
    public function testEnviaUserAgentProprioEmVezDoPadraoDoSymfony(): void
    {
        $recebido = [];
        $adapter = new SymfonyHttpClientAdapter(new MockHttpClient(function (string $method, string $url, array $options) use (&$recebido) {
            $recebido = $options['normalized_headers']['user-agent'] ?? [];

            return new MockResponse('{}', ['http_code' => 200]);
        }));

        $adapter->request('GET', 'https://api.test/cob');

        self::assertSame(['User-Agent: ' . SymfonyHttpClientAdapter::USER_AGENT], $recebido);
        self::assertStringNotContainsString('Symfony', SymfonyHttpClientAdapter::USER_AGENT);
    }

    public function testErroHttpNaoViraExcecaoNoAdapter(): void
    {
        $adapter = new SymfonyHttpClientAdapter(new MockHttpClient(new MockResponse('{"error":"x"}', ['http_code' => 422])));

        self::assertSame(422, $adapter->request('GET', 'https://api.test/x')['status']);
    }

    public function testFalhaDeRedeViraTransportExceptionSemAQueryString(): void
    {
        $adapter = new SymfonyHttpClientAdapter(new MockHttpClient(new MockResponse('', ['error' => 'sem rede'])));

        try {
            $adapter->request('GET', 'https://api.test/boletos?nossoNumero=251006142');
            self::fail('Deveria lançar TransportException.');
        } catch (TransportException $e) {
            self::assertStringContainsString('/boletos', $e->getMessage());
            self::assertStringNotContainsString('251006142', substr($e->getMessage(), 0, 45));
        }
    }
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Tests\Cobranca;

use BetoCampoy\Champs\SicrediSdk\Auth\InMemoryTokenStore;
use BetoCampoy\Champs\SicrediSdk\Auth\Psr6TokenStore;
use BetoCampoy\Champs\SicrediSdk\Cobranca\CobrancaCredentials;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\DadosContratoWebhook;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\NovoBoleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\Pagador;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\Ambiente;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\EspecieDocumento;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\FiltroMovimento;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\SituacaoBoleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoCobranca;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoPessoa;
use BetoCampoy\Champs\SicrediSdk\Cobranca\SicrediCobrancaClient;
use BetoCampoy\Champs\SicrediSdk\Contracts\TokenStoreInterface;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ApiException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\AuthenticationException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\BusinessRuleException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\RateLimitException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\TransportException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\UnsupportedInSandboxException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ValidationException;
use BetoCampoy\Champs\SicrediSdk\Tests\FakeHttpClientAdapter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class SicrediCobrancaClientTest extends TestCase
{
    private const NOSSO_NUMERO = '251006142';

    private FakeHttpClientAdapter $http;
    private int $agora = 1_000_000;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClientAdapter();
    }

    private function client(Ambiente $ambiente = Ambiente::SANDBOX, ?TokenStoreInterface $store = null): SicrediCobrancaClient
    {
        return new SicrediCobrancaClient(
            CobrancaCredentials::sandbox('api-key'),
            $ambiente,
            $this->http,
            $store ?? new InMemoryTokenStore(),
            now: fn () => $this->agora,
        );
    }

    private function respondToken(string $access = 'token-1', string $refresh = 'refresh-1'): void
    {
        $this->http->respondJson(200, ['access_token' => $access, 'refresh_token' => $refresh, 'expires_in' => 300, 'refresh_expires_in' => 1800]);
    }

    private function novoBoleto(TipoCobranca $tipo = TipoCobranca::NORMAL): NovoBoleto
    {
        return new NovoBoleto(
            $tipo,
            EspecieDocumento::DUPLICATA_MERCANTIL_INDICACAO,
            new \DateTimeImmutable('2026-12-10'),
            '500.00',
            'NF123456',
            new Pagador(TipoPessoa::FISICA, '123.456.789-09', 'JOAO DA SILVA'),
        );
    }

    public function testAutenticaComGrantPasswordNoFormatoDaDoc(): void
    {
        $this->respondToken();
        $this->http->respondJson(201, ['nossoNumero' => self::NOSSO_NUMERO]);

        $this->client()->cadastrarBoleto($this->novoBoleto());

        $auth = $this->http->calls[0];
        self::assertSame('POST', $auth['method']);
        self::assertSame('https://api-parceiro.sicredi.com.br/sb/auth/openapi/token', $auth['url']);
        self::assertSame('api-key', $auth['options']['headers']['x-api-key']);
        self::assertSame('COBRANCA', $auth['options']['headers']['context']);
        self::assertSame(
            ['grant_type' => 'password', 'username' => '123456789', 'password' => 'teste123', 'scope' => 'cobranca'],
            $auth['options']['form'],
        );
    }

    public function testCadastraBoletoComHeadersCorpoECodigosComoTexto(): void
    {
        $this->respondToken();
        $this->http->respondJson(201, [
            'linhaDigitavel' => '74891125110061420512803153351030188640000050000',
            'codigoBarras' => '74891886400000500001125100614205120315335103',
            'nossoNumero' => self::NOSSO_NUMERO,
            'txid' => null,
            'qrCode' => null,
        ]);

        $boleto = $this->client()->cadastrarBoleto($this->novoBoleto());

        $chamada = $this->http->lastCall();
        self::assertSame('POST', $chamada['method']);
        self::assertSame('https://api-parceiro.sicredi.com.br/sb/cobranca/boleto/v1/boletos', $chamada['url']);
        self::assertSame('Bearer token-1', $chamada['options']['headers']['Authorization']);
        self::assertSame('api-key', $chamada['options']['headers']['x-api-key']);
        self::assertSame('6789', $chamada['options']['headers']['cooperativa']);
        self::assertSame('03', $chamada['options']['headers']['posto']);

        $corpo = $chamada['options']['json'];
        self::assertSame('12345', $corpo['codigoBeneficiario']);
        self::assertSame('2026-12-10', $corpo['dataVencimento']);
        self::assertSame(500.0, $corpo['valor']);
        self::assertSame('12345678909', $corpo['pagador']['documento']);
        self::assertArrayNotHasKey('nossoNumero', $corpo);

        self::assertSame(self::NOSSO_NUMERO, $boleto->nossoNumero);
        self::assertFalse($boleto->temPix());
    }

    public function testReaproveitaTokenEntreChamadas(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO]);
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO]);

        $client = $this->client();
        $client->consultarBoleto(self::NOSSO_NUMERO);
        $client->consultarBoleto(self::NOSSO_NUMERO);

        self::assertCount(3, $this->http->calls);
    }

    public function testTokenSobreviveEntreProcessosNoCachePsr6(): void
    {
        $store = new Psr6TokenStore(new ArrayAdapter());
        $this->respondToken();
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO]);
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO]);

        $this->client(store: $store)->consultarBoleto(self::NOSSO_NUMERO);
        $this->client(store: $store)->consultarBoleto(self::NOSSO_NUMERO);

        self::assertCount(3, $this->http->calls, 'O segundo client deve reaproveitar o token do cache.');
    }

    public function testRenovaComRefreshTokenSemReenviarSenha(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO]);
        $this->respondToken('token-2', 'refresh-2');
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO]);

        $client = $this->client();
        $client->consultarBoleto(self::NOSSO_NUMERO);
        $this->agora += 301;
        $client->consultarBoleto(self::NOSSO_NUMERO);

        self::assertSame(['grant_type' => 'refresh_token', 'refresh_token' => 'refresh-1'], $this->http->calls[2]['options']['form']);
        self::assertSame('Bearer token-2', $this->http->lastCall()['options']['headers']['Authorization']);
    }

    public function testRefaLoginQuandoRefreshTambemExpirou(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO]);
        $this->respondToken('token-2');
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO]);

        $client = $this->client();
        $client->consultarBoleto(self::NOSSO_NUMERO);
        $this->agora += 1801;
        $client->consultarBoleto(self::NOSSO_NUMERO);

        self::assertSame('password', $this->http->calls[2]['options']['form']['grant_type']);
    }

    public function testRefreshRecusadoCaiParaLogin(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO]);
        $this->http->respondJson(400, ['error' => 'invalid_grant']);
        $this->respondToken('token-2');
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO]);

        $client = $this->client();
        $client->consultarBoleto(self::NOSSO_NUMERO);
        $this->agora += 301;
        $client->consultarBoleto(self::NOSSO_NUMERO);

        self::assertSame('refresh_token', $this->http->calls[2]['options']['form']['grant_type']);
        self::assertSame('password', $this->http->calls[3]['options']['form']['grant_type']);
        self::assertSame('Bearer token-2', $this->http->lastCall()['options']['headers']['Authorization']);
    }

    public function testErro401RefazTokenETentaUmaUnicaVez(): void
    {
        $this->respondToken();
        $this->http->respondJson(401, ['error' => 'expirado']);
        $this->respondToken('token-2');
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO]);

        $boleto = $this->client()->consultarBoleto(self::NOSSO_NUMERO);

        self::assertSame(self::NOSSO_NUMERO, $boleto->nossoNumero);
        self::assertSame('Bearer token-2', $this->http->lastCall()['options']['headers']['Authorization']);
    }

    public function testErro401PersistenteViraExcecaoSemLoop(): void
    {
        $this->respondToken();
        $this->http->respondJson(401, ['error' => 'cooperativa divergente']);
        $this->respondToken('token-2');
        $this->http->respondJson(401, ['error' => 'cooperativa divergente']);

        try {
            $this->client()->consultarBoleto(self::NOSSO_NUMERO);
            self::fail('Deveria lançar AuthenticationException.');
        } catch (AuthenticationException $e) {
            self::assertStringContainsString('cooperativa divergente', $e->getMessage());
        }
        self::assertCount(4, $this->http->calls);
    }

    public function testFalhaDeRedeNoCadastroNaoReenviaParaNaoDuplicarBoleto(): void
    {
        $this->respondToken();
        $this->http->failTransport();

        try {
            $this->client()->cadastrarBoleto($this->novoBoleto());
            self::fail('Deveria lançar TransportException.');
        } catch (TransportException) {
            self::assertCount(2, $this->http->calls);
        }
    }

    public function testMapeiaStatusParaExcecoes(): void
    {
        foreach ([
            [400, ValidationException::class],
            [422, BusinessRuleException::class],
            [429, RateLimitException::class],
            [504, ApiException::class],
        ] as [$status, $classe]) {
            $this->http = new FakeHttpClientAdapter();
            $this->respondToken();
            $this->http->respondJson($status, ['message' => 'detalhe do erro']);

            try {
                $this->client()->cadastrarBoleto($this->novoBoleto());
                self::fail('Deveria lançar ' . $classe);
            } catch (ApiException $e) {
                self::assertInstanceOf($classe, $e);
                self::assertSame($status, $e->getHttpStatus());
                self::assertStringContainsString('detalhe do erro', $e->getMessage());
            }
        }
    }

    public function testConsultaLeSituacaoELiquidacao(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, [
            'nossoNumero' => self::NOSSO_NUMERO,
            'situacao' => 'LIQUIDADO PIX',
            'valorNominal' => 99.9,
            'dadosLiquidacao' => ['data' => '2026-11-01T10:00:00-03:00', 'valor' => 99.9, 'juros' => 0],
        ]);

        $boleto = $this->client()->consultarBoleto(self::NOSSO_NUMERO);

        self::assertStringContainsString('codigoBeneficiario=12345&nossoNumero=251006142', $this->http->lastCall()['url']);
        self::assertSame(SituacaoBoleto::LIQUIDADO_PIX, $boleto->situacao);
        self::assertTrue($boleto->isLiquidado());
        self::assertSame('99.90', $boleto->valorNominal);
        self::assertSame('99.90', $boleto->liquidacao?->valor);
    }

    public function testSituacaoNovaNaoQuebraEPreservaOTexto(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO, 'situacao' => 'SITUACAO FUTURA']);

        $boleto = $this->client()->consultarBoleto(self::NOSSO_NUMERO);

        self::assertNull($boleto->situacao);
        self::assertSame('SITUACAO FUTURA', $boleto->situacaoOriginal);
        self::assertFalse($boleto->isLiquidado());
    }

    public function testComandoDeBaixaLevaBeneficiarioNoHeaderECorpoVazio(): void
    {
        $this->respondToken();
        $this->http->respondJson(202, ['transactionId' => 'abc', 'statusComando' => 'MOVIMENTO_ENVIADO', 'tipoMensagem' => 'BAIXA']);

        $aceito = $this->client()->baixarBoleto(self::NOSSO_NUMERO);

        $chamada = $this->http->lastCall();
        self::assertSame('PATCH', $chamada['method']);
        self::assertStringEndsWith('/cobranca/boleto/v1/boletos/251006142/baixa', $chamada['url']);
        self::assertSame('12345', $chamada['options']['headers']['codigoBeneficiario']);
        self::assertSame('{}', json_encode($chamada['options']['json']), 'sem corpo o Sicredi responde 400');
        self::assertSame('MOVIMENTO_ENVIADO', $aceito->statusComando);
    }

    public function testComandosEnviamOCorpoDoContrato(): void
    {
        $client = $this->client();
        $this->respondToken();
        $casos = [
            ['data-vencimento', ['dataVencimento' => '2027-01-15'], fn () => $client->alterarVencimento(self::NOSSO_NUMERO, new \DateTimeImmutable('2027-01-15'))],
            ['desconto', ['valorDesconto1' => 10.5], fn () => $client->alterarDesconto(self::NOSSO_NUMERO, '10.50')],
            ['data-desconto', ['data1' => '2026-12-01'], fn () => $client->alterarDataDesconto(self::NOSSO_NUMERO, new \DateTimeImmutable('2026-12-01'))],
            ['juros', ['valorOuPercentual' => 2.0], fn () => $client->alterarJuros(self::NOSSO_NUMERO, 2)],
            ['seu-numero', ['seuNumero' => 'NF9'], fn () => $client->alterarSeuNumero(self::NOSSO_NUMERO, 'NF9')],
            ['conceder-abatimento', ['valorAbatimento' => 5.0], fn () => $client->concederAbatimento(self::NOSSO_NUMERO, '5')],
        ];

        foreach ($casos as [$acao, $corpo, $chamar]) {
            $this->http->respondJson(202, []);
            $chamar();
            self::assertStringEndsWith('/' . $acao, $this->http->lastCall()['url']);
            self::assertSame($corpo, $this->http->lastCall()['options']['json']);
        }
    }

    public function testComandosSemCorpoUsamOsPathsDoContrato(): void
    {
        $client = $this->client();
        $this->respondToken();
        $casos = [
            'cancelar-abatimento' => $client->cancelarAbatimento(...),
            'protesto' => $client->pedirProtesto(...),
            'sustar-protesto-baixar-titulo' => $client->sustarProtestoEBaixar(...),
            'sustar-protesto-manter-titulo' => $client->sustarProtestoEManter(...),
            'cancelar-protesto-automatico' => $client->cancelarProtestoAutomatico(...),
            'negativacao' => $client->incluirNegativacao(...),
            'sustar-negativacao-baixar-titulo' => $client->excluirNegativacaoEBaixar(...),
        ];

        foreach ($casos as $acao => $comando) {
            $this->http->respondJson(202, []);
            $comando(self::NOSSO_NUMERO);
            self::assertStringEndsWith('/251006142/' . $acao, $this->http->lastCall()['url']);
        }
    }

    public function testImprimeDevolvendoOsBytesDoPdf(): void
    {
        $linha = '74891125110061420512803153351030188640000050000';
        $this->respondToken();
        $this->http->respondRaw(201, "%PDF-1.4\x00\xFF", 'application/octet-stream');

        $pdf = $this->client()->imprimirBoleto($linha);

        self::assertSame("%PDF-1.4\x00\xFF", $pdf);
        self::assertStringEndsWith('/boletos/pdf?linhaDigitavel=' . $linha, $this->http->lastCall()['url']);
    }

    public function testAutenticarSoPedeOTokenNosDoisAmbientes(): void
    {
        $this->respondToken();
        $this->client()->autenticar();

        self::assertCount(1, $this->http->calls);
        self::assertStringContainsString('/sb/auth/openapi/token', $this->http->lastCall()['url']);
    }

    public function testBuscarTitulosExigeUmParametroETrata404ComoVazio(): void
    {
        $client = $this->client(Ambiente::PRODUCAO);
        $this->respondToken();
        $this->http->respondJson(404, ['message' => 'nao encontrado']);
        self::assertSame([], $client->buscarTitulos(seuNumero: 'NF1'));

        $this->http->respondJson(200, [['seuNumero' => 'NF2', 'valorNominal' => 10]]);
        $titulos = $client->buscarTitulos(seuNumero: 'NF2');
        self::assertSame('NF2', $titulos[0]->seuNumero);
        self::assertSame('10.00', $titulos[0]->valorNominal);

        $this->expectException(\InvalidArgumentException::class);
        $client->buscarTitulos('A', 'B');
    }

    public function testConciliacaoUsaDataBrasileiraEPaginaZero(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['items' => [['nossoNumero' => self::NOSSO_NUMERO, 'valorLiquidado' => 50, 'tipoLiquidacao' => 'PIX']], 'hasNext' => true]);

        $pagina = $this->client()->liquidadosDoDia(new \DateTimeImmutable('2026-11-02'));

        self::assertStringContainsString('dia=02%2F11%2F2026', $this->http->lastCall()['url']);
        self::assertStringContainsString('pagina=0', $this->http->lastCall()['url']);
        self::assertSame('50.00', $pagina->itens[0]->valorLiquidado);
        self::assertTrue($pagina->temProxima);
    }

    public function testFrancesinhaUsaAgenciaEBeneficiario(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['resultado' => [['nossoNumero' => self::NOSSO_NUMERO, 'tipoMovimento' => 'CREDITO', 'valorMovimento' => 7]], 'pagina' => 0, 'totalPaginas' => 2, 'total' => 1001]);

        $pagina = $this->client()->movimentacoesFinanceiras(new \DateTimeImmutable('2026-11-02'), FiltroMovimento::CREDITO);

        $url = $this->http->lastCall()['url'];
        self::assertStringContainsString('/cobranca/v1/cobranca-financeiro/movimentacoes/?', $url);
        self::assertStringContainsString('beneficiario=12345&agencia=6789', $url);
        self::assertStringContainsString('tipoMovimento=CREDITO', $url);
        self::assertSame('7.00', $pagina->itens[0]->valorMovimento);
        self::assertTrue($pagina->temProxima());
    }

    public function testWebhookConsultaV2EBuscaDeTitulosSaoRecusadosNoSandboxSemChamarARede(): void
    {
        $client = $this->client();
        $chamadas = [
            fn () => $client->contratarWebhook(new DadosContratoWebhook('https://app.test/webhook')),
            fn () => $client->listarContratosWebhook(),
            fn () => $client->alterarContratoWebhook('1', new DadosContratoWebhook('https://app.test/webhook')),
            fn () => $client->consultarBoletoComDataMovimento(self::NOSSO_NUMERO),
            // Visto no sandbox real em 2026-11-26: 404 "No static resource v1/boletos/cadastrados".
            fn () => $client->buscarTitulos(seuNumero: 'NF1'),
        ];

        foreach ($chamadas as $chamada) {
            try {
                $chamada();
                self::fail('Deveria recusar no sandbox.');
            } catch (UnsupportedInSandboxException) {
                self::assertSame([], $this->http->calls);
            }
        }
    }

    public function testContrataWebhookEmProducaoComEventoGenerico(): void
    {
        $this->respondToken();
        $this->http->respondJson(201, ['idContrato' => '77', 'url' => 'https://app.test/webhook', 'contratoStatus' => 'ATIVO']);

        $contrato = $this->client(Ambiente::PRODUCAO)->contratarWebhook(new DadosContratoWebhook('https://app.test/webhook', header: 'x-segredo', token: 's3nha'));

        $chamada = $this->http->lastCall();
        self::assertSame('https://api-parceiro.sicredi.com.br/cobranca/boleto/v1/webhook/contrato/', $chamada['url']);
        self::assertSame(['LIQUIDACAO'], $chamada['options']['json']['eventos']);
        self::assertSame('12345', $chamada['options']['json']['codBeneficiario']);
        self::assertSame('s3nha', $chamada['options']['json']['token']);
        self::assertSame('77', $contrato->id);
    }

    public function testConsultaV2EnviaHeaderDataMovimento(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['nossoNumero' => self::NOSSO_NUMERO, 'dataMovimento' => '2026-11-03']);

        $boleto = $this->client(Ambiente::PRODUCAO)->consultarBoletoComDataMovimento(self::NOSSO_NUMERO);

        self::assertStringContainsString('/cobranca/boleto/v2/boletos?', $this->http->lastCall()['url']);
        self::assertSame('true', $this->http->lastCall()['options']['headers']['data-movimento']);
        self::assertSame('2026-11-03', $boleto->dataMovimento);
    }

    public function testCredenciaisNaoAparecemNoDump(): void
    {
        $dump = print_r(CobrancaCredentials::sandbox('segredo-da-chave'), true);

        self::assertStringNotContainsString('segredo-da-chave', $dump);
        self::assertStringNotContainsString('teste123', $dump);
    }
}

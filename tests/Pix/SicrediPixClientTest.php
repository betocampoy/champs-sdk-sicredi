<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Tests\Pix;

use BetoCampoy\Champs\SicrediSdk\Auth\InMemoryTokenStore;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ApiException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ForbiddenException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\NotFoundException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ValidationException;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\Devedor;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\Encargo;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\NovaCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\NovaCobrancaVencimento;
use BetoCampoy\Champs\SicrediSdk\Pix\Enum\NaturezaDevolucao;
use BetoCampoy\Champs\SicrediSdk\Pix\Enum\StatusCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\Enum\StatusDevolucao;
use BetoCampoy\Champs\SicrediSdk\Pix\PixCredentials;
use BetoCampoy\Champs\SicrediSdk\Pix\SicrediPixClient;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Periodo;
use BetoCampoy\Champs\SicrediSdk\Tests\FakeHttpClientAdapter;
use PHPUnit\Framework\TestCase;

final class SicrediPixClientTest extends TestCase
{
    private const TXID = 'abcdefghijklmnopqrstuvwxyz123456';
    private const E2E = 'E12345678202606241520abcdef12345';

    private FakeHttpClientAdapter $http;
    private int $agora = 1_000_000;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClientAdapter();
    }

    private function client(string $host = PixCredentials::HOST_PRODUCAO): SicrediPixClient
    {
        return new SicrediPixClient(
            new PixCredentials('cliente', 'segredo', '/certs/cert.pem', '/certs/key.pem', 'senha', $host),
            $this->http,
            new InMemoryTokenStore(),
            now: fn () => $this->agora,
        );
    }

    private function respondToken(string $access = 'token-1'): void
    {
        $this->http->respondJson(200, ['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => 3600]);
    }

    public function testTokenUsaBasicClientCredentialsEMtls(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['txid' => self::TXID]);

        $this->client()->consultarCobranca(self::TXID);

        $auth = $this->http->calls[0];
        self::assertSame('https://api-pix.sicredi.com.br/oauth/token', $auth['url']);
        self::assertSame('Basic ' . base64_encode('cliente:segredo'), $auth['options']['headers']['Authorization']);
        self::assertSame('client_credentials', $auth['options']['form']['grant_type']);
        self::assertSame(PixCredentials::ESCOPOS_PADRAO, $auth['options']['form']['scope']);
        self::assertSame('/certs/cert.pem', $auth['options']['mtls']['cert']);
        self::assertSame('/certs/key.pem', $auth['options']['mtls']['key']);
        self::assertSame('senha', $auth['options']['mtls']['passphrase']);
    }

    public function testChamadasDaApiTambemLevamMtlsEBearer(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['txid' => self::TXID]);

        $this->client()->consultarCobranca(self::TXID);

        $chamada = $this->http->lastCall();
        self::assertSame('https://api-pix.sicredi.com.br/api/v2/cob/' . self::TXID, $chamada['url']);
        self::assertSame('Bearer token-1', $chamada['options']['headers']['Authorization']);
        self::assertSame('/certs/cert.pem', $chamada['options']['mtls']['cert']);
    }

    public function testReaproveitaTokenEGeraOutroSoDepoisDeExpirar(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['txid' => self::TXID]);
        $this->http->respondJson(200, ['txid' => self::TXID]);
        $this->respondToken('token-2');
        $this->http->respondJson(200, ['txid' => self::TXID]);

        $client = $this->client();
        $client->consultarCobranca(self::TXID);
        $client->consultarCobranca(self::TXID);
        self::assertCount(3, $this->http->calls);

        $this->agora += 3601;
        $client->consultarCobranca(self::TXID);

        self::assertCount(5, $this->http->calls);
        self::assertSame('Bearer token-2', $this->http->lastCall()['options']['headers']['Authorization']);
    }

    public function testHostDeHomologacao(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['txid' => self::TXID]);

        $this->client(PixCredentials::HOST_HOMOLOGACAO . '/')->consultarCobranca(self::TXID);

        self::assertSame('https://api-pix-h.sicredi.com.br/oauth/token', $this->http->calls[0]['url']);
        self::assertSame('https://api-pix-h.sicredi.com.br/api/v2/cob/' . self::TXID, $this->http->lastCall()['url']);
    }

    public function testV3SoMudaCriarConsultarERevisarCobrancaImediata(): void
    {
        $this->respondToken();
        $client = new SicrediPixClient(
            new PixCredentials('cliente', 'segredo', '/c.pem', '/k.pem', versaoCobranca: 'v3'),
            $this->http,
            new InMemoryTokenStore(),
            now: fn () => $this->agora,
        );
        $cobranca = ['txid' => self::TXID];
        $pagina = ['cobs' => [], 'parametros' => ['paginacao' => ['paginaAtual' => 0, 'itensPorPagina' => 100, 'quantidadeDePaginas' => 1, 'quantidadeTotalDeItens' => 0]]];
        $periodo = Periodo::diaEmBrasilia(new \DateTimeImmutable('2026-11-03'));
        $url = fn (): string => strtok(substr($this->http->lastCall()['url'], strlen(PixCredentials::HOST_PRODUCAO)), '?');

        $this->http->respondJson(201, $cobranca);
        $client->criarCobranca(new NovaCobranca('chave', '1'));
        self::assertSame('/api/v3/cob', $url());

        $this->http->respondJson(201, $cobranca);
        $client->criarCobranca(new NovaCobranca('chave', '1'), self::TXID);
        self::assertSame('/api/v3/cob/' . self::TXID, $url());

        $this->http->respondJson(200, $cobranca);
        $client->consultarCobranca(self::TXID);
        self::assertSame('/api/v3/cob/' . self::TXID, $url());

        $this->http->respondJson(200, $cobranca);
        $client->removerCobranca(self::TXID);
        self::assertSame('/api/v3/cob/' . self::TXID, $url());

        $this->http->respondJson(200, $pagina);
        $client->listarCobrancas($periodo);
        self::assertSame('/api/v2/cob', $url());

        $this->http->respondJson(200, $cobranca);
        $client->consultarCobrancaVencimento(self::TXID);
        self::assertSame('/api/v2/cobv/' . self::TXID, $url());
    }

    public function testVersaoDeCobrancaInvalidaERecusada(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PixCredentials('cliente', 'segredo', '/c.pem', '/k.pem', versaoCobranca: 'v9');
    }

    public function testCriaCobrancaComTxidTravandoOValorPorPadrao(): void
    {
        $this->respondToken();
        $this->http->respondJson(201, ['txid' => self::TXID, 'status' => 'ATIVA', 'revisao' => 0, 'valor' => ['original' => '100.00'], 'pixCopiaECola' => '000201...', 'location' => 'pix.sicredi/loc/1', 'calendario' => ['criacao' => '2026-11-03T10:00:00Z', 'expiracao' => 3600]]);

        $cobranca = $this->client()->criarCobranca(
            new NovaCobranca('chave-pix', '100', 3600, new Devedor('12.345.678/0001-95', 'Empresa'), 'Fatura 10', ['Fatura' => '10']),
            self::TXID,
        );

        $chamada = $this->http->lastCall();
        self::assertSame('PUT', $chamada['method']);
        self::assertSame([
            'calendario' => ['expiracao' => 3600],
            'devedor' => ['cnpj' => '12345678000195', 'nome' => 'Empresa'],
            'valor' => ['original' => '100.00', 'modalidadeAlteracao' => 0],
            'chave' => 'chave-pix',
            'solicitacaoPagador' => 'Fatura 10',
            'infoAdicionais' => [['nome' => 'Fatura', 'valor' => '10']],
        ], $chamada['options']['json']);

        self::assertSame(StatusCobranca::ATIVA, $cobranca->status);
        self::assertSame('100.00', $cobranca->valorOriginal);
        self::assertSame('000201...', $cobranca->pixCopiaECola);
        self::assertSame(3600, $cobranca->expiracao);
    }

    public function testSemTxidUsaPost(): void
    {
        $this->respondToken();
        $this->http->respondJson(201, ['txid' => self::TXID]);

        $this->client()->criarCobranca(new NovaCobranca('chave', '1'));

        self::assertSame('POST', $this->http->lastCall()['method']);
        self::assertStringEndsWith('/api/v2/cob', $this->http->lastCall()['url']);
    }

    public function testCobrancaPagaTrazOPixRecebido(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['txid' => self::TXID, 'status' => 'CONCLUIDA', 'pix' => [['endToEndId' => self::E2E, 'valor' => '100.00', 'horario' => '2026-11-03T10:00:00Z']]]);

        $cobranca = $this->client()->consultarCobranca(self::TXID);

        self::assertTrue($cobranca->isPaga());
        self::assertSame(self::E2E, $cobranca->pix[0]->endToEndId);
    }

    public function testRemoverCobrancaFazPatchDoStatus(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['txid' => self::TXID, 'status' => 'REMOVIDA_PELO_USUARIO_RECEBEDOR']);

        $cobranca = $this->client()->removerCobranca(self::TXID);

        self::assertSame('PATCH', $this->http->lastCall()['method']);
        self::assertSame(['status' => 'REMOVIDA_PELO_USUARIO_RECEBEDOR'], $this->http->lastCall()['options']['json']);
        self::assertSame(StatusCobranca::REMOVIDA_PELO_USUARIO_RECEBEDOR, $cobranca->status);
    }

    public function testCobrancaComVencimentoMontaCalendarioEEncargos(): void
    {
        $this->respondToken();
        $this->http->respondJson(201, ['txid' => self::TXID, 'calendario' => ['dataDeVencimento' => '2026-12-10', 'validadeAposVencimento' => 10]]);

        $cobranca = $this->client()->criarCobrancaVencimento(self::TXID, new NovaCobrancaVencimento(
            'chave',
            '250.5',
            new \DateTimeImmutable('2026-12-10'),
            new Devedor('123.456.789-09', 'Joao'),
            10,
            multa: new Encargo(2, '2'),
            juros: new Encargo(2, '1.5'),
        ));

        $chamada = $this->http->lastCall();
        self::assertStringEndsWith('/api/v2/cobv/' . self::TXID, $chamada['url']);
        self::assertSame(['dataDeVencimento' => '2026-12-10', 'validadeAposVencimento' => 10], $chamada['options']['json']['calendario']);
        self::assertSame(['cpf' => '12345678909', 'nome' => 'Joao'], $chamada['options']['json']['devedor']);
        self::assertSame([
            'original' => '250.50',
            'multa' => ['modalidade' => 2, 'valorPerc' => '2.00'],
            'juros' => ['modalidade' => 2, 'valorPerc' => '1.50'],
        ], $chamada['options']['json']['valor']);
        self::assertSame('2026-12-10', $cobranca->dataDeVencimento);
    }

    public function testConciliacaoDoDiaUsaFaixaUtcDeBrasilia(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, [
            'parametros' => ['paginacao' => ['paginaAtual' => 0, 'itensPorPagina' => 100, 'quantidadeDePaginas' => 2, 'quantidadeTotalDeItens' => 101]],
            'pix' => [['endToEndId' => self::E2E, 'txid' => self::TXID, 'valor' => '10.00', 'horario' => '2026-11-03T12:00:00Z']],
        ]);

        $pagina = $this->client()->listarPix(Periodo::diaEmBrasilia(new \DateTimeImmutable('2026-11-03')), txIdPresente: true, documentoPagador: '123.456.789-09');

        parse_str((string) parse_url($this->http->lastCall()['url'], PHP_URL_QUERY), $query);
        $url = $this->http->lastCall()['url'];
        self::assertSame('2026-11-03T03:00:00Z', $query['inicio']);
        self::assertSame('2026-11-04T02:59:59Z', $query['fim']);
        self::assertSame('12345678909', $query['cpf']);
        self::assertSame('true', $query['txIdPresente']);
        self::assertStringContainsString('paginacao.paginaAtual=0', $url);
        self::assertStringContainsString('paginacao.itensPorPagina=100', $url);

        self::assertSame(self::E2E, $pagina->itens[0]->endToEndId);
        self::assertSame('10.00', $pagina->itens[0]->valor);
        self::assertTrue($pagina->temProxima());
    }

    /** Homologação real (2026-11-25): o dia de hoje, com fim às 02:59:59Z de amanhã, voltava 400 "(fim)". */
    public function testFimNoFuturoVaiLimitadoAoMomentoAtual(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['parametros' => ['paginacao' => ['paginaAtual' => 0, 'quantidadeDePaginas' => 0, 'quantidadeTotalDeItens' => 0]], 'pix' => []]);

        $antes = time();
        $hoje = Periodo::diaEmBrasilia(new \DateTimeImmutable());
        $this->client()->listarPix($hoje);

        parse_str((string) parse_url($this->http->lastCall()['url'], PHP_URL_QUERY), $query);
        self::assertSame(Periodo::formatar($hoje->inicio), $query['inicio']);
        $fim = (new \DateTimeImmutable($query['fim']))->getTimestamp();
        self::assertGreaterThanOrEqual($antes, $fim);
        self::assertLessThanOrEqual(time(), $fim);
    }

    public function testListaCobrancasComFiltroDeStatus(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['parametros' => ['paginacao' => ['paginaAtual' => 0, 'quantidadeDePaginas' => 1, 'quantidadeTotalDeItens' => 1]], 'cobs' => [['txid' => self::TXID, 'status' => 'ATIVA']]]);

        $pagina = $this->client()->listarCobrancasVencimento(Periodo::diaEmBrasilia(new \DateTimeImmutable('2026-11-03')), StatusCobranca::ATIVA, '12345678000195');

        self::assertStringContainsString('/api/v2/cobv?', $this->http->lastCall()['url']);
        self::assertStringContainsString('status=ATIVA', $this->http->lastCall()['url']);
        self::assertStringContainsString('cnpj=12345678000195', $this->http->lastCall()['url']);
        self::assertSame(self::TXID, $pagina->itens[0]->txid);
        self::assertFalse($pagina->temProxima());
    }

    public function testSolicitaEConsultaDevolucao(): void
    {
        $resposta = ['id' => 'D1', 'rtrId' => 'D12345678202606241520abcdef12345', 'valor' => '7.89', 'horario' => ['solicitacao' => '2026-11-03T10:00:00Z'], 'status' => 'EM_PROCESSAMENTO'];
        $this->respondToken();
        $this->http->respondJson(201, $resposta);
        $this->http->respondJson(200, ['status' => 'DEVOLVIDO', 'horario' => ['liquidacao' => '2026-11-03T10:01:00Z']] + $resposta);

        $client = $this->client();
        $pedido = $client->solicitarDevolucao(self::E2E, 'D1', '7.89', NaturezaDevolucao::ORIGINAL, 'Erro no valor');

        $chamada = $this->http->lastCall();
        self::assertSame('PUT', $chamada['method']);
        self::assertStringEndsWith('/api/v2/pix/' . self::E2E . '/devolucao/D1', $chamada['url']);
        self::assertSame(['valor' => '7.89', 'natureza' => 'ORIGINAL', 'descricao' => 'Erro no valor'], $chamada['options']['json']);
        self::assertSame(StatusDevolucao::EM_PROCESSAMENTO, $pedido->status);

        $consulta = $client->consultarDevolucao(self::E2E, 'D1');
        self::assertSame(StatusDevolucao::DEVOLVIDO, $consulta->status);
        self::assertSame('2026-11-03T10:01:00Z', $consulta->liquidadaEm);
    }

    public function testValorDevolvidoSoContaDevolucoesConcluidas(): void
    {
        $this->respondToken();
        $this->http->respondJson(200, ['endToEndId' => self::E2E, 'valor' => '100.00', 'devolucoes' => [
            ['id' => 'A', 'valor' => '0.10', 'status' => 'DEVOLVIDO'],
            ['id' => 'B', 'valor' => '0.20', 'status' => 'DEVOLVIDO'],
            ['id' => 'C', 'valor' => '50.00', 'status' => 'EM_PROCESSAMENTO'],
            ['id' => 'D', 'valor' => '30.00', 'status' => 'NAO_REALIZADO'],
        ]]);

        self::assertSame('0.30', $this->client()->consultarPix(self::E2E)->valorDevolvido());
    }

    public function testWebhookCodificaAChaveNoCaminho(): void
    {
        $client = $this->client();
        $this->respondToken();
        $this->http->respondJson(200, []);
        $client->configurarWebhook('financeiro@empresa.com', 'https://app.test/webhook');

        self::assertStringEndsWith('/api/v2/webhook/financeiro%40empresa.com', $this->http->lastCall()['url']);
        self::assertSame(['webhookUrl' => 'https://app.test/webhook'], $this->http->lastCall()['options']['json']);

        $this->http->respondJson(200, ['webhookUrl' => 'https://app.test/webhook', 'chave' => 'financeiro@empresa.com', 'cnpj' => '12345678000195']);
        self::assertSame('https://app.test/webhook', $client->consultarWebhook('financeiro@empresa.com')->webhookUrl);

        $this->http->respondRaw(204, '');
        $client->removerWebhook('financeiro@empresa.com');
        self::assertSame('DELETE', $this->http->lastCall()['method']);

        $this->http->respondJson(200, ['parametros' => ['paginacao' => ['paginaAtual' => 0, 'quantidadeDePaginas' => 1, 'quantidadeTotalDeItens' => 1]], 'webhooks' => [['webhookUrl' => 'https://app.test/webhook']]]);
        self::assertCount(1, $client->listarWebhooks()->itens);
    }

    public function testWebhookExigeHttps(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->client()->configurarWebhook('chave', 'http://app.test/webhook');
    }

    public function testErroRfc7807ViraExcecaoComViolacoes(): void
    {
        $this->respondToken();
        $this->http->respondJson(400, [
            'title' => 'Cobrança inválida.',
            'status' => 400,
            'detail' => 'A requisição não respeita o schema.',
            'violacoes' => [['razao' => 'O campo cob.chave não respeita o schema.', 'propriedade' => 'cob.chave']],
        ]);

        try {
            $this->client()->criarCobranca(new NovaCobranca('chave', '1'), self::TXID);
            self::fail('Deveria lançar ValidationException.');
        } catch (ValidationException $e) {
            self::assertStringContainsString('não respeita o schema', $e->getMessage());
            self::assertStringContainsString('cob.chave', $e->getMessage());
        }
    }

    public function testErro403ENaoEncontradoTemExcecaoPropria(): void
    {
        $client = $this->client();
        $this->respondToken();
        $this->http->respondJson(403, ['detail' => 'Privilégios insuficientes']);
        try {
            $client->consultarPix(self::E2E);
            self::fail('Deveria lançar ForbiddenException.');
        } catch (ForbiddenException $e) {
            self::assertSame(403, $e->getHttpStatus());
        }
        self::assertCount(2, $this->http->calls, '403 é certificado ou permissão: não adianta gerar outro token.');

        $this->http->respondJson(404, ['detail' => 'Cobrança não encontrada']);
        $this->expectException(NotFoundException::class);
        $client->consultarPix(self::E2E);
    }

    public function testErro401RefazTokenUmaVez(): void
    {
        $this->respondToken();
        $this->http->respondJson(401, ['detail' => 'Token inválido']);
        $this->respondToken('token-2');
        $this->http->respondJson(200, ['txid' => self::TXID]);

        $this->client()->consultarCobranca(self::TXID);

        self::assertCount(4, $this->http->calls);
        self::assertSame('Bearer token-2', $this->http->lastCall()['options']['headers']['Authorization']);
    }

    public function testRespostaDeTokenSemAccessTokenNaoVazaOCorpoNaExcecao(): void
    {
        $this->http->respondJson(200, ['segredo' => 'nao-mostrar']);

        try {
            $this->client()->consultarCobranca(self::TXID);
            self::fail('Deveria lançar ApiException.');
        } catch (ApiException $e) {
            self::assertSame('', $e->getResponseBody());
            self::assertStringNotContainsString('nao-mostrar', $e->getMessage());
        }
    }

    public function testValidaIdentificadoresAntesDeChamarARede(): void
    {
        $client = $this->client();
        $casos = [
            fn () => $client->consultarCobranca('curto'),
            fn () => $client->consultarPix('curto'),
            fn () => $client->solicitarDevolucao(self::E2E, 'id com espaço', '1'),
            fn () => $client->listarPix(Periodo::diaEmBrasilia(new \DateTimeImmutable()), documentoPagador: '123'),
            fn () => $client->listarPix(Periodo::diaEmBrasilia(new \DateTimeImmutable()), itensPorPagina: 1001),
        ];

        foreach ($casos as $caso) {
            try {
                $caso();
                self::fail('Deveria recusar.');
            } catch (\InvalidArgumentException) {
                self::assertSame([], $this->http->calls);
            }
        }
    }

    public function testDevedorAceitaCnpjAlfanumericoERecusaOutrosDocumentos(): void
    {
        self::assertSame(['cnpj' => '12ABC34501DE35', 'nome' => 'Empresa'], (new Devedor('12.ABC.345/01DE-35', 'Empresa'))->toArray());

        $this->expectException(\InvalidArgumentException::class);
        new Devedor('123', 'Fulano');
    }

    public function testCredenciaisNaoAparecemNoDump(): void
    {
        $dump = print_r(new PixCredentials('cliente', 'segredo-do-cliente', 'c.pem', 'k.pem', 'senha-da-chave'), true);

        self::assertStringNotContainsString('segredo-do-cliente', $dump);
        self::assertStringNotContainsString('senha-da-chave', $dump);
    }
}

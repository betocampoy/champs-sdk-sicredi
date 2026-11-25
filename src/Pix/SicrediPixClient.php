<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix;

use BetoCampoy\Champs\SicrediSdk\Auth\InMemoryTokenStore;
use BetoCampoy\Champs\SicrediSdk\Contracts\HttpClientAdapterInterface;
use BetoCampoy\Champs\SicrediSdk\Contracts\TokenStoreInterface;
use BetoCampoy\Champs\SicrediSdk\Http\ResponseErrors;
use BetoCampoy\Champs\SicrediSdk\Http\SymfonyHttpClientAdapter;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\Cobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\Devolucao;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\NovaCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\NovaCobrancaVencimento;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\Pagina;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\PixRecebido;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\WebhookPix;
use BetoCampoy\Champs\SicrediSdk\Pix\Enum\NaturezaDevolucao;
use BetoCampoy\Champs\SicrediSdk\Pix\Enum\StatusCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Periodo;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Txid;
use BetoCampoy\Champs\SicrediSdk\Support\Documento;
use BetoCampoy\Champs\SicrediSdk\Support\Valor;

/**
 * Client da API Pix do Sicredi (padrão Bacen, `/api/v2`, com a cobrança imediata
 * na versão de `PixCredentials::$versaoCobranca`), para UMA conta. Toda chamada,
 * inclusive a do token, leva o certificado mTLS.
 *
 * ```php
 * $pix = SicrediPixClient::create($credenciais, new Psr6TokenStore($cache));
 * $cobranca = $pix->criarCobranca(new NovaCobranca($chave, '100.00'), Txid::gerar());
 * ```
 */
final class SicrediPixClient implements SicrediPixInterface
{
    private const API = '/api/v2';

    private readonly PixTokenManager $tokens;

    /** @param (\Closure(): int)|null $now relógio em segundos, trocável nos testes */
    public function __construct(
        private readonly PixCredentials $credentials,
        private readonly HttpClientAdapterInterface $http,
        TokenStoreInterface $tokenStore,
        private readonly float $timeout = 30.0,
        ?\Closure $now = null,
    ) {
        $this->tokens = new PixTokenManager($credentials, $http, $tokenStore, $timeout, $now);
    }

    /** Em produção, passe um `Psr6TokenStore`: gerar token em excesso pode causar bloqueio. */
    public static function create(
        PixCredentials $credentials,
        ?TokenStoreInterface $tokenStore = null,
        ?HttpClientAdapterInterface $http = null,
        float $timeout = 30.0,
    ): self {
        return new self($credentials, $http ?? new SymfonyHttpClientAdapter(), $tokenStore ?? new InMemoryTokenStore(), $timeout);
    }

    public function criarCobranca(NovaCobranca $cobranca, ?string $txid = null): Cobranca
    {
        $response = $txid === null
            ? $this->request('POST', '/cob', json: $cobranca->toArray())
            : $this->request('PUT', '/cob/' . Txid::validar($txid), json: $cobranca->toArray());

        return Cobranca::fromArray(ResponseErrors::decode($response));
    }

    public function consultarCobranca(string $txid, ?int $revisao = null): Cobranca
    {
        return $this->consultar('/cob/', $txid, $revisao);
    }

    public function revisarCobranca(string $txid, array $campos): Cobranca
    {
        return $this->revisar('/cob/', $txid, $campos);
    }

    public function removerCobranca(string $txid): Cobranca
    {
        return $this->revisar('/cob/', $txid, ['status' => StatusCobranca::REMOVIDA_PELO_USUARIO_RECEBEDOR->value]);
    }

    public function listarCobrancas(Periodo $periodo, ?StatusCobranca $status = null, ?string $documentoDevedor = null, int $pagina = 0, int $itensPorPagina = 100): Pagina
    {
        return $this->listarCobs('/cob', $periodo, $status, $documentoDevedor, $pagina, $itensPorPagina);
    }

    public function criarCobrancaVencimento(string $txid, NovaCobrancaVencimento $cobranca): Cobranca
    {
        $response = $this->request('PUT', '/cobv/' . Txid::validar($txid), json: $cobranca->toArray());

        return Cobranca::fromArray(ResponseErrors::decode($response));
    }

    public function consultarCobrancaVencimento(string $txid, ?int $revisao = null): Cobranca
    {
        return $this->consultar('/cobv/', $txid, $revisao);
    }

    public function revisarCobrancaVencimento(string $txid, array $campos): Cobranca
    {
        return $this->revisar('/cobv/', $txid, $campos);
    }

    public function removerCobrancaVencimento(string $txid): Cobranca
    {
        return $this->revisar('/cobv/', $txid, ['status' => StatusCobranca::REMOVIDA_PELO_USUARIO_RECEBEDOR->value]);
    }

    public function listarCobrancasVencimento(Periodo $periodo, ?StatusCobranca $status = null, ?string $documentoDevedor = null, int $pagina = 0, int $itensPorPagina = 100): Pagina
    {
        return $this->listarCobs('/cobv', $periodo, $status, $documentoDevedor, $pagina, $itensPorPagina);
    }

    public function consultarPix(string $endToEndId): PixRecebido
    {
        return PixRecebido::fromArray(ResponseErrors::decode($this->request('GET', '/pix/' . self::e2e($endToEndId))));
    }

    public function listarPix(
        Periodo $periodo,
        ?string $txid = null,
        ?bool $txIdPresente = null,
        ?bool $devolucaoPresente = null,
        ?string $documentoPagador = null,
        int $pagina = 0,
        int $itensPorPagina = 100,
    ): Pagina {
        $query = self::queryPeriodo($periodo, $pagina, $itensPorPagina) + self::queryDocumento($documentoPagador) + [
            'txid' => $txid,
            'txIdPresente' => self::booleano($txIdPresente),
            'devolucaoPresente' => self::booleano($devolucaoPresente),
        ];

        return Pagina::fromArray(
            ResponseErrors::decode($this->request('GET', '/pix', query: $query)),
            'pix',
            static fn (array $item) => PixRecebido::fromArray($item),
        );
    }

    public function solicitarDevolucao(string $endToEndId, string $id, float|string $valor, NaturezaDevolucao $natureza = NaturezaDevolucao::ORIGINAL, ?string $descricao = null): Devolucao
    {
        if ($descricao !== null && mb_strlen($descricao) > 140) {
            throw new \InvalidArgumentException('Descrição da devolução tem no máximo 140 caracteres.');
        }

        $corpo = array_filter([
            'valor' => Valor::paraPix($valor, 'Valor da devolução'),
            'natureza' => $natureza->value,
            'descricao' => $descricao,
        ], static fn ($campo) => $campo !== null);

        return Devolucao::fromArray(ResponseErrors::decode(
            $this->request('PUT', self::caminhoDevolucao($endToEndId, $id), json: $corpo),
        ));
    }

    public function consultarDevolucao(string $endToEndId, string $id): Devolucao
    {
        return Devolucao::fromArray(ResponseErrors::decode($this->request('GET', self::caminhoDevolucao($endToEndId, $id))));
    }

    public function configurarWebhook(string $chave, string $webhookUrl): void
    {
        if (!str_starts_with(strtolower($webhookUrl), 'https://')) {
            throw new \InvalidArgumentException('URL do webhook deve ser HTTPS.');
        }

        $this->request('PUT', '/webhook/' . rawurlencode($chave), json: ['webhookUrl' => $webhookUrl]);
    }

    public function consultarWebhook(string $chave): WebhookPix
    {
        return WebhookPix::fromArray(ResponseErrors::decode($this->request('GET', '/webhook/' . rawurlencode($chave))));
    }

    public function removerWebhook(string $chave): void
    {
        $this->request('DELETE', '/webhook/' . rawurlencode($chave));
    }

    public function listarWebhooks(int $pagina = 0, int $itensPorPagina = 100): Pagina
    {
        return Pagina::fromArray(
            ResponseErrors::decode($this->request('GET', '/webhook', query: [
                'paginacao.paginaAtual' => $pagina,
                'paginacao.itensPorPagina' => $itensPorPagina,
            ])),
            'webhooks',
            static fn (array $item) => WebhookPix::fromArray($item),
        );
    }

    private function consultar(string $base, string $txid, ?int $revisao): Cobranca
    {
        return Cobranca::fromArray(ResponseErrors::decode(
            $this->request('GET', $base . Txid::validar($txid), query: ['revisao' => $revisao]),
        ));
    }

    private function revisar(string $base, string $txid, array $campos): Cobranca
    {
        return Cobranca::fromArray(ResponseErrors::decode(
            $this->request('PATCH', $base . Txid::validar($txid), json: $campos),
        ));
    }

    private function listarCobs(string $path, Periodo $periodo, ?StatusCobranca $status, ?string $documento, int $pagina, int $itensPorPagina): Pagina
    {
        $query = self::queryPeriodo($periodo, $pagina, $itensPorPagina) + self::queryDocumento($documento) + ['status' => $status?->value];

        return Pagina::fromArray(
            ResponseErrors::decode($this->request('GET', $path, query: $query)),
            'cobs',
            static fn (array $item) => Cobranca::fromArray($item),
        );
    }

    private static function caminhoDevolucao(string $endToEndId, string $id): string
    {
        if (!preg_match('/^[a-zA-Z0-9]{1,35}$/', $id)) {
            throw new \InvalidArgumentException('Id da devolução deve ser alfanumérico, com até 35 caracteres.');
        }

        return '/pix/' . self::e2e($endToEndId) . '/devolucao/' . $id;
    }

    private static function e2e(string $endToEndId): string
    {
        if (!preg_match('/^[a-zA-Z0-9]{32}$/', $endToEndId)) {
            throw new \InvalidArgumentException('EndToEndId deve ser alfanumérico, com 32 caracteres.');
        }

        return $endToEndId;
    }

    private static function queryPeriodo(Periodo $periodo, int $pagina, int $itensPorPagina): array
    {
        if ($pagina < 0 || $itensPorPagina < 1 || $itensPorPagina > 1000) {
            throw new \InvalidArgumentException('Página deve ser >= 0 e itens por página de 1 a 1000.');
        }

        // O Sicredi recusa `fim` no futuro (400 "... semanticamente errada. (fim)"), o que quebraria a
        // consulta do dia de hoje: o fim vai limitado ao momento atual.
        $agora = new \DateTimeImmutable();

        return [
            'inicio' => Periodo::formatar($periodo->inicio),
            'fim' => Periodo::formatar(min($periodo->fim, $agora)),
            'paginacao.paginaAtual' => $pagina,
            'paginacao.itensPorPagina' => $itensPorPagina,
        ];
    }

    private static function queryDocumento(?string $documento): array
    {
        if ($documento === null) {
            return [];
        }

        $limpo = Documento::limpar($documento);
        if (Documento::isCpf($limpo)) {
            return ['cpf' => $limpo];
        }
        if (Documento::isCnpj($limpo)) {
            return ['cnpj' => $limpo];
        }

        throw new \InvalidArgumentException('Filtro de documento deve ser um CPF ou CNPJ.');
    }

    private static function booleano(?bool $valor): ?string
    {
        return $valor === null ? null : ($valor ? 'true' : 'false');
    }

    /**
     * Um 401 descarta o token e tenta uma única vez com outro. Nada mais é repetido:
     * depois de uma falha de rede, a aplicação confere pelo txid ou id de devolução.
     *
     * @return array{status:int, headers:array, body:string}
     */
    private function request(string $method, string $path, array $query = [], ?array $json = null): array
    {
        $url = $this->credentials->host . $this->base($method, $path) . $path;
        $query = array_filter($query, static fn ($valor) => $valor !== null);
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $options = [
            'headers' => ['Content-Type' => 'application/json'],
            'mtls' => $this->credentials->mtls(),
            'timeout' => $this->timeout,
        ];
        if ($json !== null) {
            $options['json'] = $json;
        }

        $response = $this->http->request($method, $url, $this->comToken($options));
        if ($response['status'] === 401) {
            $this->tokens->invalidate();
            $response = $this->http->request($method, $url, $this->comToken($options));
        }
        ResponseErrors::throwIfError($response);

        return $response;
    }

    /** A listagem de cobranças imediatas fica em `/api/v2` mesmo na collection, que usa v3 no resto. */
    private function base(string $method, string $path): string
    {
        $cobrancaImediata = str_starts_with($path, '/cob/') || ($path === '/cob' && $method === 'POST');

        return $cobrancaImediata ? '/api/' . $this->credentials->versaoCobranca : self::API;
    }

    private function comToken(array $options): array
    {
        $options['headers']['Authorization'] = 'Bearer ' . $this->tokens->accessToken();

        return $options;
    }
}

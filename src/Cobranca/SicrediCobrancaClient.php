<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca;

use BetoCampoy\Champs\SicrediSdk\Auth\InMemoryTokenStore;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\Boleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\BoletoCadastrado;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\ComandoAceito;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\ContratoWebhook;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\DadosContratoWebhook;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\NovoBoleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\PaginaLiquidados;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\PaginaMovimentacoes;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\TituloCadastrado;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\Ambiente;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\FiltroMovimento;
use BetoCampoy\Champs\SicrediSdk\Contracts\HttpClientAdapterInterface;
use BetoCampoy\Champs\SicrediSdk\Contracts\TokenStoreInterface;
use BetoCampoy\Champs\SicrediSdk\Exceptions\NotFoundException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\UnsupportedInSandboxException;
use BetoCampoy\Champs\SicrediSdk\Http\ResponseErrors;
use BetoCampoy\Champs\SicrediSdk\Http\SymfonyHttpClientAdapter;
use BetoCampoy\Champs\SicrediSdk\Support\Read;
use BetoCampoy\Champs\SicrediSdk\Support\Valor;

/**
 * Client da API de Cobrança do Sicredi (contrato OpenAPI v3.9.1), para UMA conta.
 *
 * ```php
 * $cobranca = SicrediCobrancaClient::create($credenciais, Ambiente::SANDBOX, new Psr6TokenStore($cache));
 * $boleto = $cobranca->cadastrarBoleto($novoBoleto);
 * ```
 */
final class SicrediCobrancaClient implements SicrediCobrancaInterface
{
    private const BOLETOS = '/cobranca/boleto/v1/boletos';
    private const WEBHOOK = '/cobranca/boleto/v1/webhook';

    private readonly CobrancaTokenManager $tokens;

    /** @param (\Closure(): int)|null $now relógio em segundos, trocável nos testes */
    public function __construct(
        private readonly CobrancaCredentials $credentials,
        private readonly Ambiente $ambiente,
        private readonly HttpClientAdapterInterface $http,
        TokenStoreInterface $tokenStore,
        private readonly float $timeout = 30.0,
        ?\Closure $now = null,
    ) {
        $this->tokens = new CobrancaTokenManager($credentials, $ambiente, $http, $tokenStore, $timeout, $now);
    }

    /** Em produção, passe um `Psr6TokenStore`: cada request PHP é um processo novo. */
    public static function create(
        CobrancaCredentials $credentials,
        Ambiente $ambiente,
        ?TokenStoreInterface $tokenStore = null,
        ?HttpClientAdapterInterface $http = null,
        float $timeout = 30.0,
    ): self {
        return new self($credentials, $ambiente, $http ?? new SymfonyHttpClientAdapter(), $tokenStore ?? new InMemoryTokenStore(), $timeout);
    }

    public function cadastrarBoleto(NovoBoleto $boleto): BoletoCadastrado
    {
        $response = $this->request('POST', self::BOLETOS, json: $boleto->toArray($this->credentials->codigoBeneficiario));

        return BoletoCadastrado::fromArray(ResponseErrors::decode($response));
    }

    public function consultarBoleto(string $nossoNumero): Boleto
    {
        return $this->consultar(self::BOLETOS, $nossoNumero);
    }

    public function consultarBoletoComDataMovimento(string $nossoNumero): Boleto
    {
        $this->exigirProducao('A consulta v2');

        return $this->consultar('/cobranca/boleto/v2/boletos', $nossoNumero, ['data-movimento' => 'true']);
    }

    public function buscarTitulos(?string $idTituloEmpresa = null, ?string $seuNumero = null): array
    {
        if (($idTituloEmpresa === null) === ($seuNumero === null)) {
            throw new \InvalidArgumentException('Informe exatamente um: idTituloEmpresa ou seuNumero.');
        }
        // Visto no sandbox em 2026-11-26: 404 "No static resource v1/boletos/cadastrados".
        $this->exigirProducao('A busca de títulos cadastrados');

        try {
            $response = $this->request('GET', self::BOLETOS . '/cadastrados', query: [
                'codigoBeneficiario' => $this->credentials->codigoBeneficiario,
                'idTituloEmpresa' => $idTituloEmpresa,
                'seuNumero' => $seuNumero,
            ]);
        } catch (NotFoundException) {
            return [];
        }

        return array_values(array_map(
            static fn (array $item) => TituloCadastrado::fromArray($item),
            array_filter(ResponseErrors::decode($response), 'is_array'),
        ));
    }

    public function autenticar(): void
    {
        $this->tokens->accessToken();
    }

    public function imprimirBoleto(string $linhaDigitavel): string
    {
        if (!preg_match('/^\d{47}$/', $linhaDigitavel)) {
            throw new \InvalidArgumentException('Linha digitável deve ter 47 dígitos.');
        }

        return $this->request('GET', self::BOLETOS . '/pdf', query: ['linhaDigitavel' => $linhaDigitavel], contaHeaders: false)['body'];
    }

    public function baixarBoleto(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'baixa');
    }

    public function alterarVencimento(string $nossoNumero, \DateTimeInterface $dataVencimento): ComandoAceito
    {
        return $this->comando($nossoNumero, 'data-vencimento', ['dataVencimento' => $dataVencimento->format('Y-m-d')]);
    }

    public function alterarDesconto(string $nossoNumero, float|string|null $valor1, float|string|null $valor2 = null, float|string|null $valor3 = null): ComandoAceito
    {
        $corpo = [];
        foreach ([1 => $valor1, 2 => $valor2, 3 => $valor3] as $i => $valor) {
            if ($valor !== null) {
                $corpo['valorDesconto' . $i] = Valor::paraCobranca($valor, 'Desconto');
            }
        }

        return $this->comando($nossoNumero, 'desconto', $corpo);
    }

    public function alterarDataDesconto(string $nossoNumero, ?\DateTimeInterface $data1, ?\DateTimeInterface $data2 = null, ?\DateTimeInterface $data3 = null): ComandoAceito
    {
        $corpo = [];
        foreach ([1 => $data1, 2 => $data2, 3 => $data3] as $i => $data) {
            if ($data !== null) {
                $corpo['data' . $i] = $data->format('Y-m-d');
            }
        }

        return $this->comando($nossoNumero, 'data-desconto', $corpo);
    }

    public function alterarJuros(string $nossoNumero, float|string $valorOuPercentual): ComandoAceito
    {
        return $this->comando($nossoNumero, 'juros', ['valorOuPercentual' => Valor::paraCobranca($valorOuPercentual, 'Juros')]);
    }

    public function alterarSeuNumero(string $nossoNumero, string $seuNumero): ComandoAceito
    {
        if ($seuNumero === '' || mb_strlen($seuNumero) > 10) {
            throw new \InvalidArgumentException('Seu número deve ter de 1 a 10 caracteres.');
        }

        return $this->comando($nossoNumero, 'seu-numero', ['seuNumero' => $seuNumero]);
    }

    public function concederAbatimento(string $nossoNumero, float|string $valor): ComandoAceito
    {
        $abatimento = Valor::paraCobranca($valor, 'Abatimento');
        if ($abatimento <= 0) {
            throw new \InvalidArgumentException('Abatimento deve ser maior que zero.');
        }

        return $this->comando($nossoNumero, 'conceder-abatimento', ['valorAbatimento' => $abatimento]);
    }

    public function cancelarAbatimento(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'cancelar-abatimento');
    }

    public function pedirProtesto(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'protesto');
    }

    public function sustarProtestoEBaixar(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'sustar-protesto-baixar-titulo');
    }

    public function sustarProtestoEManter(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'sustar-protesto-manter-titulo');
    }

    public function cancelarProtestoAutomatico(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'cancelar-protesto-automatico');
    }

    public function incluirNegativacao(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'negativacao');
    }

    public function excluirNegativacaoEBaixar(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'sustar-negativacao-baixar-titulo');
    }

    public function cancelarSplit(string $nossoNumero, ?array $parcelas = null): int
    {
        $corpo = ['codigoBeneficiario' => $this->credentials->codigoBeneficiario, 'nossoNumero' => self::nossoNumero($nossoNumero)];
        if ($parcelas !== null) {
            $corpo['numeroParcelas'] = array_values($parcelas);
        }

        $response = $this->request('PATCH', self::BOLETOS . '/split/cancelar-split', json: $corpo);

        return Read::int(ResponseErrors::decode($response), 'parcelasCanceladas') ?? 0;
    }

    public function liberarRepasseSplit(string $nossoNumero): void
    {
        $this->request('PATCH', self::BOLETOS . '/split/liberar-repasse', json: [
            'codigoBeneficiario' => $this->credentials->codigoBeneficiario,
            'nossoNumero' => self::nossoNumero($nossoNumero),
        ]);
    }

    public function liquidadosDoDia(\DateTimeInterface $dia, int $pagina = 0, ?string $cpfCnpjBeneficiarioFinal = null): PaginaLiquidados
    {
        $response = $this->request('GET', self::BOLETOS . '/liquidados/dia', query: [
            'codigoBeneficiario' => $this->credentials->codigoBeneficiario,
            'dia' => $dia->format('d/m/Y'),
            'pagina' => $pagina,
            'cpfCnpjBeneficiarioFinal' => $cpfCnpjBeneficiarioFinal,
        ]);

        return PaginaLiquidados::fromArray(ResponseErrors::decode($response));
    }

    public function movimentacoesFinanceiras(\DateTimeInterface $dataLancamento, FiltroMovimento $tipo = FiltroMovimento::AMBOS, int $pagina = 0): PaginaMovimentacoes
    {
        $response = $this->request('GET', '/cobranca/v1/cobranca-financeiro/movimentacoes/', query: [
            'beneficiario' => $this->credentials->codigoBeneficiario,
            'agencia' => $this->credentials->cooperativa,
            'dataLancamento' => $dataLancamento->format('d/m/Y'),
            'tipoMovimento' => $tipo->value,
            'pagina' => $pagina,
        ], contaHeaders: false);

        return PaginaMovimentacoes::fromArray(ResponseErrors::decode($response));
    }

    public function contratarWebhook(DadosContratoWebhook $dados): ContratoWebhook
    {
        $this->exigirProducao('O webhook');
        $response = $this->request('POST', self::WEBHOOK . '/contrato/', json: $this->corpoWebhook($dados), contaHeaders: false);

        return ContratoWebhook::fromArray(ResponseErrors::decode($response));
    }

    public function listarContratosWebhook(): array
    {
        $this->exigirProducao('O webhook');
        $response = $this->request('GET', self::WEBHOOK . '/contratos/', query: [
            'cooperativa' => $this->credentials->cooperativa,
            'posto' => $this->credentials->posto,
            'beneficiario' => $this->credentials->codigoBeneficiario,
        ], contaHeaders: false);

        return array_values(array_map(
            static fn (array $item) => ContratoWebhook::fromArray($item),
            array_filter(ResponseErrors::decode($response), 'is_array'),
        ));
    }

    public function alterarContratoWebhook(string $id, DadosContratoWebhook $dados): ContratoWebhook
    {
        $this->exigirProducao('O webhook');
        $response = $this->request('PUT', self::WEBHOOK . '/contrato/' . rawurlencode($id), json: $this->corpoWebhook($dados), contaHeaders: false);

        return ContratoWebhook::fromArray(ResponseErrors::decode($response));
    }

    private function consultar(string $path, string $nossoNumero, array $headers = []): Boleto
    {
        $response = $this->request('GET', $path, query: [
            'codigoBeneficiario' => $this->credentials->codigoBeneficiario,
            'nossoNumero' => self::nossoNumero($nossoNumero),
        ], headers: $headers);

        return Boleto::fromArray(ResponseErrors::decode($response));
    }

    private function comando(string $nossoNumero, string $acao, ?array $corpo = null): ComandoAceito
    {
        $response = $this->request(
            'PATCH',
            self::BOLETOS . '/' . self::nossoNumero($nossoNumero) . '/' . $acao,
            // Sem corpo o Sicredi responde 400 sem detalhe (baixa em produção, 2026-12-22): vai `{}`.
            json: $corpo ?? new \stdClass(),
            headers: ['codigoBeneficiario' => $this->credentials->codigoBeneficiario],
        );

        return ComandoAceito::fromArray(ResponseErrors::decode($response));
    }

    private function corpoWebhook(DadosContratoWebhook $dados): array
    {
        return $dados->toArray($this->credentials->cooperativa, $this->credentials->posto, $this->credentials->codigoBeneficiario);
    }

    private function exigirProducao(string $operacao): void
    {
        if ($this->ambiente !== Ambiente::PRODUCAO) {
            throw new UnsupportedInSandboxException($operacao . ' do Sicredi só existe em Produção.');
        }
    }

    private static function nossoNumero(string $nossoNumero): string
    {
        if (!preg_match('/^\d{9}$/', $nossoNumero)) {
            throw new \InvalidArgumentException('Nosso número deve ter 9 dígitos.');
        }

        return $nossoNumero;
    }

    /**
     * Um 401 descarta o token e tenta uma única vez com outro: a requisição não foi
     * processada, então é seguro repetir. Nada mais é repetido, para não duplicar boleto.
     *
     * @return array{status:int, headers:array, body:string}
     */
    private function request(string $method, string $path, array $query = [], mixed $json = null, array $headers = [], bool $contaHeaders = true): array
    {
        $url = $this->ambiente->baseUrl() . $path;
        $query = array_filter($query, static fn ($valor) => $valor !== null);
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $base = ['Content-Type' => 'application/json', 'x-api-key' => $this->credentials->apiKey];
        if ($contaHeaders) {
            $base['cooperativa'] = $this->credentials->cooperativa;
            $base['posto'] = $this->credentials->posto;
        }
        $options = ['headers' => $base + $headers, 'timeout' => $this->timeout];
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

    private function comToken(array $options): array
    {
        $options['headers']['Authorization'] = 'Bearer ' . $this->tokens->accessToken();

        return $options;
    }
}

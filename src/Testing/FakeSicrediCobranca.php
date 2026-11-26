<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Testing;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\Boleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\BoletoCadastrado;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\ComandoAceito;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\ContratoWebhook;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\DadosContratoWebhook;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\NovoBoleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\PaginaLiquidados;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\PaginaMovimentacoes;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\FiltroMovimento;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoCobranca;
use BetoCampoy\Champs\SicrediSdk\Cobranca\SicrediCobrancaInterface;
use BetoCampoy\Champs\SicrediSdk\Exceptions\BusinessRuleException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\NotFoundException;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\TituloCadastrado;

/**
 * Simulador em memória para os testes da aplicação: sem rede e sem credencial.
 * Diferente do Sicredi real, aplica os comandos na hora, não de forma assíncrona.
 */
final class FakeSicrediCobranca implements SicrediCobrancaInterface
{
    /** @var array<string, array<string,mixed>> resposta de consulta, por nosso número */
    private array $boletos = [];

    /** @var array<string, NovoBoleto> */
    private array $cadastros = [];

    /** @var array<string, list<array<string,mixed>>> liquidações por dia Y-m-d */
    private array $liquidados = [];

    /** @var array<string, ContratoWebhook> */
    private array $contratos = [];

    /** @var list<array{nossoNumero:string, comando:string, dados:array<mixed>}> */
    public array $comandos = [];

    private int $sequencial = 0;

    public function cadastrarBoleto(NovoBoleto $boleto): BoletoCadastrado
    {
        $nossoNumero = $boleto->nossoNumero ?? sprintf('261%06d', ++$this->sequencial);
        if (isset($this->boletos[$nossoNumero])) {
            throw new BusinessRuleException('Nosso número já cadastrado.', 422);
        }

        $hibrido = $boleto->tipoCobranca === TipoCobranca::HIBRIDO;
        $linha = str_pad($nossoNumero, 47, '7', STR_PAD_LEFT);
        $txid = $hibrido ? md5($nossoNumero) : null;
        $qrCode = $hibrido ? '00020101fake' . $nossoNumero : null;

        $this->cadastros[$nossoNumero] = $boleto;
        $this->boletos[$nossoNumero] = [
            'nossoNumero' => $nossoNumero,
            'seuNumero' => $boleto->seuNumero,
            'idTituloEmpresa' => $boleto->idTituloEmpresa,
            'linhaDigitavel' => $linha,
            'codigoBarras' => substr($linha, 0, 44),
            'dataVencimento' => $boleto->dataVencimento->format('Y-m-d'),
            'valorNominal' => (float) $boleto->valor,
            'situacao' => $hibrido ? 'EM CARTEIRA PIX' : 'EM CARTEIRA',
            'txId' => $txid,
            'codigoQrCode' => $qrCode,
        ];

        return new BoletoCadastrado($nossoNumero, $linha, substr($linha, 0, 44), $txid, $qrCode, null, null);
    }

    public function consultarBoleto(string $nossoNumero): Boleto
    {
        return Boleto::fromArray($this->boleto($nossoNumero));
    }

    public function consultarBoletoComDataMovimento(string $nossoNumero): Boleto
    {
        return $this->consultarBoleto($nossoNumero);
    }

    /** Quantas vezes `autenticar()` foi chamado (o "testar conexão" da aplicação). */
    public int $autenticacoes = 0;

    public function autenticar(): void
    {
        ++$this->autenticacoes;
    }

    public function buscarTitulos(?string $idTituloEmpresa = null, ?string $seuNumero = null): array
    {
        if (($idTituloEmpresa === null) === ($seuNumero === null)) {
            throw new \InvalidArgumentException('Informe exatamente um: idTituloEmpresa ou seuNumero.');
        }

        $encontrados = [];
        foreach ($this->boletos as $boleto) {
            if (($idTituloEmpresa !== null && $boleto['idTituloEmpresa'] === $idTituloEmpresa) || ($seuNumero !== null && $boleto['seuNumero'] === $seuNumero)) {
                $encontrados[] = TituloCadastrado::fromArray($boleto);
            }
        }

        return $encontrados;
    }

    public function imprimirBoleto(string $linhaDigitavel): string
    {
        foreach ($this->boletos as $boleto) {
            if ($boleto['linhaDigitavel'] === $linhaDigitavel) {
                return '%PDF-fake ' . $boleto['nossoNumero'];
            }
        }

        throw new NotFoundException('Boleto não encontrado.', 404);
    }

    public function baixarBoleto(string $nossoNumero): ComandoAceito
    {
        $aceito = $this->comando($nossoNumero, 'BAIXA');
        $this->boletos[$nossoNumero]['situacao'] = 'BAIXADO POR SOLICITACAO';

        return $aceito;
    }

    public function alterarVencimento(string $nossoNumero, \DateTimeInterface $dataVencimento): ComandoAceito
    {
        $aceito = $this->comando($nossoNumero, 'DATA_VENCIMENTO', [$dataVencimento->format('Y-m-d')]);
        $this->boletos[$nossoNumero]['dataVencimento'] = $dataVencimento->format('Y-m-d');

        return $aceito;
    }

    public function alterarDesconto(string $nossoNumero, float|string|null $valor1, float|string|null $valor2 = null, float|string|null $valor3 = null): ComandoAceito
    {
        return $this->comando($nossoNumero, 'DESCONTO', [$valor1, $valor2, $valor3]);
    }

    public function alterarDataDesconto(string $nossoNumero, ?\DateTimeInterface $data1, ?\DateTimeInterface $data2 = null, ?\DateTimeInterface $data3 = null): ComandoAceito
    {
        return $this->comando($nossoNumero, 'DATA_DESCONTO', [$data1, $data2, $data3]);
    }

    public function alterarJuros(string $nossoNumero, float|string $valorOuPercentual): ComandoAceito
    {
        return $this->comando($nossoNumero, 'JUROS', [$valorOuPercentual]);
    }

    public function alterarSeuNumero(string $nossoNumero, string $seuNumero): ComandoAceito
    {
        $aceito = $this->comando($nossoNumero, 'SEU_NUMERO', [$seuNumero]);
        $this->boletos[$nossoNumero]['seuNumero'] = $seuNumero;

        return $aceito;
    }

    public function concederAbatimento(string $nossoNumero, float|string $valor): ComandoAceito
    {
        return $this->comando($nossoNumero, 'CONCEDER_ABATIMENTO', [$valor]);
    }

    public function cancelarAbatimento(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'CANCELAR_ABATIMENTO');
    }

    public function pedirProtesto(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'PROTESTO');
    }

    public function sustarProtestoEBaixar(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'SUSTAR_PROTESTO_BAIXAR');
    }

    public function sustarProtestoEManter(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'SUSTAR_PROTESTO_MANTER');
    }

    public function cancelarProtestoAutomatico(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'CANCELAR_PROTESTO_AUTOMATICO');
    }

    public function incluirNegativacao(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'NEGATIVACAO');
    }

    public function excluirNegativacaoEBaixar(string $nossoNumero): ComandoAceito
    {
        return $this->comando($nossoNumero, 'SUSTAR_NEGATIVACAO_BAIXAR');
    }

    public function cancelarSplit(string $nossoNumero, ?array $parcelas = null): int
    {
        $this->comando($nossoNumero, 'CANCELAR_SPLIT', [$parcelas]);

        return $parcelas === null ? 1 : count($parcelas);
    }

    public function liberarRepasseSplit(string $nossoNumero): void
    {
        $this->comando($nossoNumero, 'LIBERAR_REPASSE');
    }

    public function liquidadosDoDia(\DateTimeInterface $dia, int $pagina = 0, ?string $cpfCnpjBeneficiarioFinal = null): PaginaLiquidados
    {
        return PaginaLiquidados::fromArray(['items' => $pagina === 0 ? ($this->liquidados[$dia->format('Y-m-d')] ?? []) : [], 'hasNext' => false]);
    }

    public function movimentacoesFinanceiras(\DateTimeInterface $dataLancamento, FiltroMovimento $tipo = FiltroMovimento::AMBOS, int $pagina = 0): PaginaMovimentacoes
    {
        return new PaginaMovimentacoes([], $pagina, 0, 0);
    }

    public function contratarWebhook(DadosContratoWebhook $dados): ContratoWebhook
    {
        $id = 'fake-' . (count($this->contratos) + 1);

        return $this->contratos[$id] = new ContratoWebhook($id, $dados->url, $dados->urlStatus->value, $dados->contratoStatus->value, ['LIQUIDACAO']);
    }

    public function listarContratosWebhook(): array
    {
        return array_values($this->contratos);
    }

    public function alterarContratoWebhook(string $id, DadosContratoWebhook $dados): ContratoWebhook
    {
        if (!isset($this->contratos[$id])) {
            throw new NotFoundException('Contrato não encontrado.', 404);
        }

        return $this->contratos[$id] = new ContratoWebhook($id, $dados->url, $dados->urlStatus->value, $dados->contratoStatus->value, ['LIQUIDACAO']);
    }

    /** Simula o pagamento do boleto, como aconteceria no banco. */
    public function simularLiquidacao(string $nossoNumero, float|string|null $valor = null, \DateTimeInterface $data = new \DateTimeImmutable(), string $canal = 'PIX'): void
    {
        $boleto = $this->boleto($nossoNumero);
        $pago = (float) ($valor ?? $boleto['valorNominal']);

        $this->boletos[$nossoNumero]['situacao'] = 'LIQUIDADO ' . $canal;
        $this->boletos[$nossoNumero]['dadosLiquidacao'] = ['data' => $data->format(\DATE_ATOM), 'valor' => $pago];
        $this->liquidados[$data->format('Y-m-d')][] = [
            'nossoNumero' => $nossoNumero,
            'seuNumero' => $boleto['seuNumero'],
            'dataPagamento' => $data->format('Y-m-d'),
            'valor' => $boleto['valorNominal'],
            'valorLiquidado' => $pago,
            'tipoLiquidacao' => $canal,
        ];
    }

    /** Corpo de um evento de webhook de liquidação, para testar o endpoint da aplicação. */
    public function eventoWebhook(string $nossoNumero, string $movimento = 'LIQUIDACAO_PIX'): string
    {
        return (string) json_encode(['nossoNumero' => $nossoNumero, 'movimento' => $movimento]);
    }

    public function cadastroDe(string $nossoNumero): ?NovoBoleto
    {
        return $this->cadastros[$nossoNumero] ?? null;
    }

    private function boleto(string $nossoNumero): array
    {
        return $this->boletos[$nossoNumero] ?? throw new NotFoundException('Boleto não encontrado.', 404);
    }

    private function comando(string $nossoNumero, string $comando, array $dados = []): ComandoAceito
    {
        $situacao = (string) $this->boleto($nossoNumero)['situacao'];
        if (str_starts_with($situacao, 'LIQUIDADO') || str_starts_with($situacao, 'BAIXADO')) {
            throw new BusinessRuleException(sprintf('Título %s não aceita comandos.', $situacao), 422);
        }

        $this->comandos[] = ['nossoNumero' => $nossoNumero, 'comando' => $comando, 'dados' => $dados];

        return new ComandoAceito(md5(uniqid('', true)), $nossoNumero, 'MOVIMENTO_ENVIADO', $comando, date('Y-m-d'), date(\DATE_ATOM));
    }
}

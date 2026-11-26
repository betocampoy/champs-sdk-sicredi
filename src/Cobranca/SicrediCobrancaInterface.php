<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\Boleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\BoletoCadastrado;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\ComandoAceito;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\ContratoWebhook;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\DadosContratoWebhook;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\NovoBoleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\PaginaLiquidados;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\PaginaMovimentacoes;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\TituloCadastrado;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\FiltroMovimento;

/** API de Cobrança (boletos). Injete sempre esta interface, nunca a classe. */
interface SicrediCobrancaInterface
{
    public function cadastrarBoleto(NovoBoleto $boleto): BoletoCadastrado;

    public function consultarBoleto(string $nossoNumero): Boleto;

    /** Consulta v2, só em Produção: `dataMovimento` traz o próximo dia útil em liquidações de fim de semana. */
    public function consultarBoletoComDataMovimento(string $nossoNumero): Boleto;

    /**
     * Títulos já cadastrados, para evitar duplicidade. Informe exatamente um dos
     * dois parâmetros. O Sicredi só busca títulos emitidos há menos de 48 horas.
     * Só em Produção: o sandbox não tem o recurso (404 "No static resource v1/boletos/cadastrados")
     * e o SDK lança UnsupportedInSandboxException.
     *
     * @return list<TituloCadastrado> vazia quando não encontra
     */
    public function buscarTitulos(?string $idTituloEmpresa = null, ?string $seuNumero = null): array;

    /**
     * Só autentica (token novo ou o do cache), sem consultar nada: o "testar conexão". Credencial
     * recusada lança AuthenticationException. Funciona nos dois ambientes.
     */
    public function autenticar(): void;

    /** @return string bytes do PDF. Não recalcula encargos alterados via API. */
    public function imprimirBoleto(string $linhaDigitavel): string;

    public function baixarBoleto(string $nossoNumero): ComandoAceito;

    public function alterarVencimento(string $nossoNumero, \DateTimeInterface $dataVencimento): ComandoAceito;

    public function alterarDesconto(string $nossoNumero, float|string|null $valor1, float|string|null $valor2 = null, float|string|null $valor3 = null): ComandoAceito;

    public function alterarDataDesconto(string $nossoNumero, ?\DateTimeInterface $data1, ?\DateTimeInterface $data2 = null, ?\DateTimeInterface $data3 = null): ComandoAceito;

    public function alterarJuros(string $nossoNumero, float|string $valorOuPercentual): ComandoAceito;

    public function alterarSeuNumero(string $nossoNumero, string $seuNumero): ComandoAceito;

    public function concederAbatimento(string $nossoNumero, float|string $valor): ComandoAceito;

    public function cancelarAbatimento(string $nossoNumero): ComandoAceito;

    public function pedirProtesto(string $nossoNumero): ComandoAceito;

    public function sustarProtestoEBaixar(string $nossoNumero): ComandoAceito;

    public function sustarProtestoEManter(string $nossoNumero): ComandoAceito;

    public function cancelarProtestoAutomatico(string $nossoNumero): ComandoAceito;

    public function incluirNegativacao(string $nossoNumero): ComandoAceito;

    public function excluirNegativacaoEBaixar(string $nossoNumero): ComandoAceito;

    /** @param list<string>|null $parcelas null cancela todas */
    public function cancelarSplit(string $nossoNumero, ?array $parcelas = null): int;

    public function liberarRepasseSplit(string $nossoNumero): void;

    /** @param int $pagina começa em 0; cada página tem até 500 registros */
    public function liquidadosDoDia(\DateTimeInterface $dia, int $pagina = 0, ?string $cpfCnpjBeneficiarioFinal = null): PaginaLiquidados;

    /** @param int $pagina começa em 0; cada página tem até 1.000 registros */
    public function movimentacoesFinanceiras(\DateTimeInterface $dataLancamento, FiltroMovimento $tipo = FiltroMovimento::AMBOS, int $pagina = 0): PaginaMovimentacoes;

    /** Só em Produção. Cada beneficiário tem um contrato por cooperativa. */
    public function contratarWebhook(DadosContratoWebhook $dados): ContratoWebhook;

    /** @return list<ContratoWebhook> só em Produção */
    public function listarContratosWebhook(): array;

    /** Só em Produção. */
    public function alterarContratoWebhook(string $id, DadosContratoWebhook $dados): ContratoWebhook;
}

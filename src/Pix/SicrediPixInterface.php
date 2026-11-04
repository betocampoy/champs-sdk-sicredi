<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix;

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

/**
 * API Pix (recebimento e conciliação). Pagar Pix a terceiros é outra API do
 * Sicredi (Multipag) e não faz parte deste contrato.
 */
interface SicrediPixInterface
{
    /** @param string|null $txid null deixa o Sicredi gerar. Com `Txid::gerar()`, a aplicação guarda o txid antes da chamada e consegue conferir depois de uma falha de rede. */
    public function criarCobranca(NovaCobranca $cobranca, ?string $txid = null): Cobranca;

    public function consultarCobranca(string $txid, ?int $revisao = null): Cobranca;

    /** @param array<string,mixed> $campos campos do PATCH /cob/{txid} no padrão Bacen */
    public function revisarCobranca(string $txid, array $campos): Cobranca;

    public function removerCobranca(string $txid): Cobranca;

    /** @return Pagina<Cobranca> */
    public function listarCobrancas(Periodo $periodo, ?StatusCobranca $status = null, ?string $documentoDevedor = null, int $pagina = 0, int $itensPorPagina = 100): Pagina;

    public function criarCobrancaVencimento(string $txid, NovaCobrancaVencimento $cobranca): Cobranca;

    public function consultarCobrancaVencimento(string $txid, ?int $revisao = null): Cobranca;

    /** @param array<string,mixed> $campos campos do PATCH /cobv/{txid} no padrão Bacen */
    public function revisarCobrancaVencimento(string $txid, array $campos): Cobranca;

    public function removerCobrancaVencimento(string $txid): Cobranca;

    /** @return Pagina<Cobranca> */
    public function listarCobrancasVencimento(Periodo $periodo, ?StatusCobranca $status = null, ?string $documentoDevedor = null, int $pagina = 0, int $itensPorPagina = 100): Pagina;

    public function consultarPix(string $endToEndId): PixRecebido;

    /**
     * Conciliação por período. `Periodo::diaEmBrasilia()` monta o dia de Brasília em UTC.
     *
     * @return Pagina<PixRecebido>
     */
    public function listarPix(
        Periodo $periodo,
        ?string $txid = null,
        ?bool $txIdPresente = null,
        ?bool $devolucaoPresente = null,
        ?string $documentoPagador = null,
        int $pagina = 0,
        int $itensPorPagina = 100,
    ): Pagina;

    /** Até 90 dias depois do recebimento. `$id` é escolhido pela aplicação e identifica o pedido. */
    public function solicitarDevolucao(string $endToEndId, string $id, float|string $valor, NaturezaDevolucao $natureza = NaturezaDevolucao::ORIGINAL, ?string $descricao = null): Devolucao;

    public function consultarDevolucao(string $endToEndId, string $id): Devolucao;

    /** O Sicredi notifica em `{webhookUrl}/pix`, e só Pix com txid. */
    public function configurarWebhook(string $chave, string $webhookUrl): void;

    public function consultarWebhook(string $chave): WebhookPix;

    public function removerWebhook(string $chave): void;

    /** @return Pagina<WebhookPix> */
    public function listarWebhooks(int $pagina = 0, int $itensPorPagina = 100): Pagina;
}

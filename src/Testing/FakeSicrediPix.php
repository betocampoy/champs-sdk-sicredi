<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Testing;

use BetoCampoy\Champs\SicrediSdk\Exceptions\NotFoundException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ValidationException;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\Cobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\Devolucao;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\NovaCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\NovaCobrancaVencimento;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\Pagina;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\PixRecebido;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\WebhookPix;
use BetoCampoy\Champs\SicrediSdk\Pix\Enum\NaturezaDevolucao;
use BetoCampoy\Champs\SicrediSdk\Pix\Enum\StatusCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\SicrediPixInterface;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Periodo;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Txid;

/** Simulador em memória da API Pix para os testes da aplicação: sem rede e sem certificado. */
final class FakeSicrediPix implements SicrediPixInterface
{
    /** @var array<string, array<string,mixed>> */
    private array $cobrancas = [];

    /** @var array<string, array<string,mixed>> */
    private array $pix = [];

    /** @var array<string, string> chave => URL */
    public array $webhooks = [];

    private int $sequencial = 0;

    public function criarCobranca(NovaCobranca $cobranca, ?string $txid = null): Cobranca
    {
        return $this->registrar($txid ?? Txid::gerar(), $cobranca->toArray());
    }

    public function consultarCobranca(string $txid, ?int $revisao = null): Cobranca
    {
        return Cobranca::fromArray($this->cobranca($txid));
    }

    public function revisarCobranca(string $txid, array $campos): Cobranca
    {
        $atual = $this->cobranca($txid);
        $this->cobrancas[$txid] = array_replace_recursive($atual, $campos, ['revisao' => $atual['revisao'] + 1]);

        return Cobranca::fromArray($this->cobrancas[$txid]);
    }

    public function removerCobranca(string $txid): Cobranca
    {
        return $this->revisarCobranca($txid, ['status' => StatusCobranca::REMOVIDA_PELO_USUARIO_RECEBEDOR->value]);
    }

    public function listarCobrancas(Periodo $periodo, ?StatusCobranca $status = null, ?string $documentoDevedor = null, int $pagina = 0, int $itensPorPagina = 100): Pagina
    {
        return $this->paginaCobrancas($status, false);
    }

    public function criarCobrancaVencimento(string $txid, NovaCobrancaVencimento $cobranca): Cobranca
    {
        return $this->registrar(Txid::validar($txid), $cobranca->toArray());
    }

    public function consultarCobrancaVencimento(string $txid, ?int $revisao = null): Cobranca
    {
        return $this->consultarCobranca($txid);
    }

    public function revisarCobrancaVencimento(string $txid, array $campos): Cobranca
    {
        return $this->revisarCobranca($txid, $campos);
    }

    public function removerCobrancaVencimento(string $txid): Cobranca
    {
        return $this->removerCobranca($txid);
    }

    public function listarCobrancasVencimento(Periodo $periodo, ?StatusCobranca $status = null, ?string $documentoDevedor = null, int $pagina = 0, int $itensPorPagina = 100): Pagina
    {
        return $this->paginaCobrancas($status, true);
    }

    public function consultarPix(string $endToEndId): PixRecebido
    {
        return PixRecebido::fromArray($this->pix[$endToEndId] ?? throw new NotFoundException('Pix não encontrado.', 404));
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
        $itens = [];
        foreach ($this->pix as $pix) {
            $horario = new \DateTimeImmutable($pix['horario']);
            if ($horario < $periodo->inicio || $horario > $periodo->fim) {
                continue;
            }
            if ($txid !== null && ($pix['txid'] ?? null) !== $txid) {
                continue;
            }
            if ($txIdPresente !== null && isset($pix['txid']) !== $txIdPresente) {
                continue;
            }
            if ($devolucaoPresente !== null && !empty($pix['devolucoes']) !== $devolucaoPresente) {
                continue;
            }
            $itens[] = PixRecebido::fromArray($pix);
        }

        return new Pagina($itens, 0, 1, count($itens));
    }

    public function solicitarDevolucao(string $endToEndId, string $id, float|string $valor, NaturezaDevolucao $natureza = NaturezaDevolucao::ORIGINAL, ?string $descricao = null): Devolucao
    {
        $pix = $this->consultarPix($endToEndId);
        $pedido = (float) $valor;
        if (round((float) $pix->valorDevolvido() + $pedido, 2) > (float) $pix->valor) {
            throw new ValidationException('Devolução maior que o saldo do Pix.', 400);
        }

        $devolucao = [
            'id' => $id,
            'rtrId' => 'D' . substr(md5($endToEndId . $id), 0, 31),
            'valor' => number_format($pedido, 2, '.', ''),
            'natureza' => $natureza->value,
            'descricao' => $descricao,
            'horario' => ['solicitacao' => date(\DATE_ATOM), 'liquidacao' => date(\DATE_ATOM)],
            'status' => 'DEVOLVIDO',
        ];
        $this->pix[$endToEndId]['devolucoes'][] = $devolucao;

        return Devolucao::fromArray($devolucao);
    }

    public function consultarDevolucao(string $endToEndId, string $id): Devolucao
    {
        foreach ($this->pix[$endToEndId]['devolucoes'] ?? [] as $devolucao) {
            if ($devolucao['id'] === $id) {
                return Devolucao::fromArray($devolucao);
            }
        }

        throw new NotFoundException('Devolução não encontrada.', 404);
    }

    public function configurarWebhook(string $chave, string $webhookUrl): void
    {
        $this->webhooks[$chave] = $webhookUrl;
    }

    public function consultarWebhook(string $chave): WebhookPix
    {
        if (!isset($this->webhooks[$chave])) {
            throw new NotFoundException('Webhook não encontrado.', 404);
        }

        return new WebhookPix($this->webhooks[$chave], $chave, null, null);
    }

    public function removerWebhook(string $chave): void
    {
        unset($this->webhooks[$chave]);
    }

    public function listarWebhooks(int $pagina = 0, int $itensPorPagina = 100): Pagina
    {
        $itens = [];
        foreach ($this->webhooks as $chave => $url) {
            $itens[] = new WebhookPix($url, $chave, null, null);
        }

        return new Pagina($itens, 0, 1, count($itens));
    }

    /** Simula o pagamento da cobrança e devolve o corpo do webhook que o Sicredi enviaria. */
    public function simularPagamento(string $txid, float|string|null $valor = null, \DateTimeInterface $horario = new \DateTimeImmutable()): string
    {
        $cobranca = $this->cobranca($txid);
        $pix = $this->simularPixRecebido($valor ?? $cobranca['valor']['original'], $txid, $horario);

        $this->cobrancas[$txid]['status'] = StatusCobranca::CONCLUIDA->value;
        $this->cobrancas[$txid]['pix'][] = $pix;

        return (string) json_encode(['pix' => [$pix]]);
    }

    /**
     * Pix recebido sem cobrança, como por chave ou QR estático: não gera webhook.
     *
     * @return array<string,mixed>
     */
    public function simularPixRecebido(float|string $valor, ?string $txid = null, \DateTimeInterface $horario = new \DateTimeImmutable()): array
    {
        $endToEndId = 'E' . str_pad((string) ++$this->sequencial, 31, '0', STR_PAD_LEFT);
        $pix = array_filter([
            'endToEndId' => $endToEndId,
            'txid' => $txid,
            'valor' => number_format((float) $valor, 2, '.', ''),
            'horario' => $horario->format(\DATE_ATOM),
        ], static fn ($campo) => $campo !== null);

        return $this->pix[$endToEndId] = $pix;
    }

    private function registrar(string $txid, array $corpo): Cobranca
    {
        Txid::validar($txid);
        if (isset($this->cobrancas[$txid])) {
            throw new ValidationException('txid já utilizado.', 400);
        }

        $corpo['txid'] = $txid;
        $corpo['revisao'] = 0;
        $corpo['status'] = StatusCobranca::ATIVA->value;
        // Como o Sicredi devolve: UTC com "Z" (homologação real, 2026-11-25), não o fuso local.
        $corpo['calendario']['criacao'] = gmdate('Y-m-d\TH:i:s\Z');
        $corpo['pixCopiaECola'] = '00020101fake' . $txid;
        $this->cobrancas[$txid] = $corpo;

        return Cobranca::fromArray($corpo);
    }

    private function cobranca(string $txid): array
    {
        return $this->cobrancas[$txid] ?? throw new NotFoundException('Cobrança não encontrada.', 404);
    }

    private function paginaCobrancas(?StatusCobranca $status, bool $comVencimento): Pagina
    {
        $itens = [];
        foreach ($this->cobrancas as $cobranca) {
            if (isset($cobranca['calendario']['dataDeVencimento']) !== $comVencimento) {
                continue;
            }
            if ($status === null || $cobranca['status'] === $status->value) {
                $itens[] = Cobranca::fromArray($cobranca);
            }
        }

        return new Pagina($itens, 0, 1, count($itens));
    }
}

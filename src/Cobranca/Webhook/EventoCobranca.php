<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Webhook;

use BetoCampoy\Champs\SicrediSdk\Exceptions\InvalidWebhookException;
use BetoCampoy\Champs\SicrediSdk\Support\Read;

/**
 * Notificação de liquidação recebida no webhook. É só um AVISO: a API não assina
 * os eventos, então a baixa financeira deve sair de `consultarBoleto()`.
 *
 * A doc oficial não publica o corpo do evento. Só `nossoNumero` é exigido; `$movimento`
 * e `$idEvento` são leitura de melhor esforço, a confirmar com o primeiro evento real.
 */
final class EventoCobranca
{
    public function __construct(
        public readonly string $nossoNumero,
        public readonly ?string $movimento,
        public readonly ?string $idEvento,
        public readonly array $raw,
    ) {}

    public static function fromJson(string $corpo): self
    {
        $data = json_decode($corpo, true);
        if (!is_array($data)) {
            throw new InvalidWebhookException('Corpo do webhook de cobrança não é JSON.');
        }

        $nossoNumero = Read::string($data, 'nossoNumero');
        if ($nossoNumero === null || !preg_match('/^\d{1,9}$/', $nossoNumero)) {
            throw new InvalidWebhookException('Webhook de cobrança sem nossoNumero válido.');
        }

        return new self(
            str_pad($nossoNumero, 9, '0', STR_PAD_LEFT),
            Read::string($data, 'movimento'),
            Read::string($data, 'idEventoWebhook'),
            $data,
        );
    }

    public function isEstorno(): bool
    {
        return $this->movimento !== null && str_starts_with($this->movimento, 'ESTORNO');
    }
}

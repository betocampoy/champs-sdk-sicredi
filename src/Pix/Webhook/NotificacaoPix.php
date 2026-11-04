<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Webhook;

use BetoCampoy\Champs\SicrediSdk\Exceptions\InvalidWebhookException;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\PixRecebido;

/**
 * Corpo do POST que o Sicredi envia para `{webhookUrl}/pix`. Só chegam Pix com
 * txid e devoluções em status final: Pix sem txid exige conciliação por `listarPix()`.
 * Antes da baixa financeira, confirme o recebimento com `consultarPix()`.
 */
final class NotificacaoPix
{
    /** @param list<PixRecebido> $pix */
    public function __construct(public readonly array $pix) {}

    public static function fromJson(string $corpo): self
    {
        $data = json_decode($corpo, true);
        if (!is_array($data) || !is_array($data['pix'] ?? null)) {
            throw new InvalidWebhookException('Corpo do webhook Pix sem a lista "pix".');
        }

        $pix = [];
        foreach ($data['pix'] as $item) {
            if (!is_array($item) || !isset($item['endToEndId']) || !is_string($item['endToEndId'])) {
                throw new InvalidWebhookException('Webhook Pix com item sem endToEndId.');
            }
            $pix[] = PixRecebido::fromArray($item);
        }

        return new self($pix);
    }
}

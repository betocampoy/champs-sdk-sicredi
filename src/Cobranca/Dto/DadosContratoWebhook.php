<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\StatusWebhook;

/**
 * Dados do contrato de webhook. `header` e `token` são enviados pelo Sicredi em
 * cada evento e são a única proteção do endpoint: a API não assina as notificações.
 * O guia oficial cita os dois campos, mas o OpenAPI v3.9.1 não os lista.
 */
final class DadosContratoWebhook
{
    public function __construct(
        public readonly string $url,
        public readonly StatusWebhook $urlStatus = StatusWebhook::ATIVO,
        public readonly StatusWebhook $contratoStatus = StatusWebhook::ATIVO,
        public readonly ?string $nomeResponsavel = null,
        public readonly ?string $email = null,
        public readonly ?string $telefone = null,
        public readonly ?bool $enviarIdTituloEmpresa = null,
        public readonly ?string $header = null,
        #[\SensitiveParameter]
        public readonly ?string $token = null,
    ) {
        if (!str_starts_with(strtolower($url), 'https://') || strlen($url) > 256) {
            throw new \InvalidArgumentException('URL do webhook deve ser HTTPS, com até 256 caracteres.');
        }
    }

    public function toArray(string $cooperativa, string $posto, string $codigoBeneficiario): array
    {
        return array_filter([
            'cooperativa' => $cooperativa,
            'posto' => $posto,
            'codBeneficiario' => $codigoBeneficiario,
            // Na contratação vai o valor genérico; o contrato entrega os eventos granulares.
            'eventos' => ['LIQUIDACAO'],
            'url' => $this->url,
            'urlStatus' => $this->urlStatus->value,
            'contratoStatus' => $this->contratoStatus->value,
            'nomeResponsavel' => $this->nomeResponsavel,
            'email' => $this->email,
            'telefone' => $this->telefone,
            'enviarIdTituloEmpresa' => $this->enviarIdTituloEmpresa,
            'header' => $this->header,
            'token' => $this->token,
        ], static fn ($valor) => $valor !== null);
    }

    public function __debugInfo(): array
    {
        return ['url' => $this->url, 'header' => $this->header, 'token' => $this->token === null ? null : '***'];
    }
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca;

/**
 * Credenciais de UMA conta de cobrança. O código de acesso é por conta e o par
 * x-api-key + código de acesso é diferente em cada ambiente: quem integra várias
 * contas cria um client para cada uma.
 */
final class CobrancaCredentials
{
    public function __construct(
        #[\SensitiveParameter]
        public readonly string $apiKey,
        public readonly string $codigoBeneficiario,
        public readonly string $cooperativa,
        public readonly string $posto,
        #[\SensitiveParameter]
        public readonly string $codigoAcesso,
    ) {
        if ($apiKey === '') {
            throw new \InvalidArgumentException('x-api-key não informada.');
        }
        if ($codigoAcesso === '') {
            throw new \InvalidArgumentException('Código de acesso não informado.');
        }
        if (!preg_match('/^\d{5}$/', $codigoBeneficiario)) {
            throw new \InvalidArgumentException('Código do beneficiário deve ter 5 dígitos, com zeros à esquerda.');
        }
        if (!preg_match('/^\d{4}$/', $cooperativa)) {
            throw new \InvalidArgumentException('Cooperativa deve ter 4 dígitos, com zeros à esquerda.');
        }
        // O OpenAPI pede 2 dígitos, mas o guia do Nosso Número admite posto alfanumérico.
        if (!preg_match('/^[0-9A-Za-z]{2}$/', $posto)) {
            throw new \InvalidArgumentException('Posto deve ter 2 posições, com zeros à esquerda.');
        }
    }

    /** Dados de teste fixos do sandbox, publicados pelo Sicredi. Só a x-api-key é da sua aplicação. */
    public static function sandbox(#[\SensitiveParameter] string $apiKey): self
    {
        return new self($apiKey, '12345', '6789', '03', 'teste123');
    }

    /** Username da autenticação: beneficiário + cooperativa, sem separador. */
    public function username(): string
    {
        return $this->codigoBeneficiario . $this->cooperativa;
    }

    public function __debugInfo(): array
    {
        return [
            'apiKey' => '***',
            'codigoBeneficiario' => $this->codigoBeneficiario,
            'cooperativa' => $this->cooperativa,
            'posto' => $this->posto,
            'codigoAcesso' => '***',
        ];
    }
}

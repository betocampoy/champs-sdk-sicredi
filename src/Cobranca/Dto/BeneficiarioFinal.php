<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoPessoa;
use BetoCampoy\Champs\SicrediSdk\Support\Documento;

/** Destinatário real do crédito, só quando o boleto é emitido por um intermediário. */
final class BeneficiarioFinal
{
    public readonly string $documento;

    public function __construct(
        public readonly TipoPessoa $tipoPessoa,
        string $documento,
        public readonly string $nome,
        public readonly ?string $logradouro = null,
        public readonly ?string $numeroEndereco = null,
        public readonly ?string $cidade = null,
        public readonly ?string $uf = null,
        public readonly ?string $cep = null,
        public readonly ?string $telefone = null,
        public readonly ?string $email = null,
    ) {
        $this->documento = Documento::limpar($documento);
        if ($this->documento === '' || strlen($this->documento) > 14) {
            throw new \InvalidArgumentException('Documento do beneficiário final inválido.');
        }
        if ($nome === '' || mb_strlen($nome) > 40) {
            throw new \InvalidArgumentException('Nome do beneficiário final deve ter de 1 a 40 caracteres.');
        }
    }

    public function toArray(): array
    {
        return array_filter([
            'tipoPessoa' => $this->tipoPessoa->value,
            'documento' => $this->documento,
            'nome' => $this->nome,
            'logradouro' => $this->logradouro,
            'numeroEndereco' => $this->numeroEndereco,
            'cidade' => $this->cidade,
            'uf' => $this->uf,
            'cep' => $this->cep,
            'telefone' => $this->telefone,
            'email' => $this->email,
        ], static fn ($valor) => $valor !== null);
    }
}

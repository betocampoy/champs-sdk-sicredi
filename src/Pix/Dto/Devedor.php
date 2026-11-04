<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Dto;

use BetoCampoy\Champs\SicrediSdk\Support\Documento;

final class Devedor
{
    public readonly string $documento;

    public function __construct(string $documento, public readonly string $nome)
    {
        $this->documento = Documento::limpar($documento);
        if (!Documento::isCpf($this->documento) && !Documento::isCnpj($this->documento)) {
            throw new \InvalidArgumentException('Documento do devedor deve ser um CPF ou CNPJ.');
        }
        if ($nome === '' || mb_strlen($nome) > 200) {
            throw new \InvalidArgumentException('Nome do devedor deve ter de 1 a 200 caracteres.');
        }
    }

    public function toArray(): array
    {
        return [
            Documento::isCpf($this->documento) ? 'cpf' : 'cnpj' => $this->documento,
            'nome' => $this->nome,
        ];
    }
}

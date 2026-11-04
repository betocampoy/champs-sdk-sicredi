<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoPessoa;
use BetoCampoy\Champs\SicrediSdk\Support\Documento;

/**
 * Quem paga o boleto. O endereço é opcional na API, mas passa a ser obrigatório
 * quando o beneficiário tem validação de CEP ou em protesto e negativação.
 * Textos acima do limite são recusados: abreviar razão social é decisão da aplicação.
 */
final class Pagador
{
    public readonly string $documento;
    public readonly ?string $cep;

    public function __construct(
        public readonly TipoPessoa $tipoPessoa,
        string $documento,
        public readonly string $nome,
        public readonly ?string $endereco = null,
        public readonly ?string $cidade = null,
        public readonly ?string $uf = null,
        ?string $cep = null,
        public readonly ?string $telefone = null,
        public readonly ?string $email = null,
    ) {
        $this->documento = Documento::limpar($documento);
        $this->cep = $cep === null ? null : (preg_replace('/\D/', '', $cep) ?? '');

        if ($this->documento === '' || strlen($this->documento) > 14) {
            throw new \InvalidArgumentException('Documento do pagador inválido.');
        }
        self::maximo($nome, 40, 'Nome do pagador');
        if ($nome === '') {
            throw new \InvalidArgumentException('Nome do pagador não informado.');
        }
        self::maximo($endereco, 40, 'Endereço do pagador');
        self::maximo($cidade, 40, 'Cidade do pagador');
        self::maximo($telefone, 11, 'Telefone do pagador');
        self::maximo($email, 40, 'E-mail do pagador');
        if ($uf !== null && !preg_match('/^[A-Z]{2}$/', $uf)) {
            throw new \InvalidArgumentException('UF do pagador deve ter 2 letras maiúsculas.');
        }
        if ($this->cep !== null && !preg_match('/^\d{8}$/', $this->cep)) {
            throw new \InvalidArgumentException('CEP do pagador deve ter 8 dígitos.');
        }
    }

    public function temEnderecoCompleto(): bool
    {
        return $this->endereco !== null && $this->cidade !== null && $this->uf !== null && $this->cep !== null;
    }

    public function toArray(): array
    {
        return array_filter([
            'tipoPessoa' => $this->tipoPessoa->value,
            'documento' => $this->documento,
            'nome' => $this->nome,
            'endereco' => $this->endereco,
            'cidade' => $this->cidade,
            'uf' => $this->uf,
            'cep' => $this->cep,
            'telefone' => $this->telefone,
            'email' => $this->email,
        ], static fn ($valor) => $valor !== null);
    }

    private static function maximo(?string $valor, int $limite, string $campo): void
    {
        if ($valor !== null && mb_strlen($valor) > $limite) {
            throw new \InvalidArgumentException(sprintf('%s excede %d caracteres.', $campo, $limite));
        }
    }
}

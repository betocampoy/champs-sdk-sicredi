<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Dto;

/** Regras dos campos comuns às cobranças imediata e com vencimento. */
final class Campos
{
    private function __construct() {}

    /** @param array<string,string> $infoAdicionais */
    public static function validar(string $chave, ?string $solicitacaoPagador, array $infoAdicionais): void
    {
        if ($chave === '' || mb_strlen($chave) > 77) {
            throw new \InvalidArgumentException('Chave Pix deve ter de 1 a 77 caracteres.');
        }
        if ($solicitacaoPagador !== null && mb_strlen($solicitacaoPagador) > 140) {
            throw new \InvalidArgumentException('Solicitação ao pagador tem no máximo 140 caracteres.');
        }
        foreach ($infoAdicionais as $nome => $valor) {
            if (mb_strlen((string) $nome) > 50 || mb_strlen((string) $valor) > 200) {
                throw new \InvalidArgumentException('Informação adicional: nome até 50 e valor até 200 caracteres.');
            }
        }
    }

    /**
     * @param array<string,string> $infoAdicionais
     * @return list<array{nome:string, valor:string}>|null
     */
    public static function infoAdicionais(array $infoAdicionais): ?array
    {
        if ($infoAdicionais === []) {
            return null;
        }

        $lista = [];
        foreach ($infoAdicionais as $nome => $valor) {
            $lista[] = ['nome' => (string) $nome, 'valor' => (string) $valor];
        }

        return $lista;
    }
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Enum;

enum SituacaoBoleto: string
{
    case EM_CARTEIRA = 'EM CARTEIRA';
    case EM_CARTEIRA_PIX = 'EM CARTEIRA PIX';
    case VENCIDO = 'VENCIDO';
    case LIQUIDADO = 'LIQUIDADO';
    case LIQUIDADO_CARTORIO = 'LIQUIDADO CARTORIO';
    case LIQUIDADO_REDE = 'LIQUIDADO REDE';
    case LIQUIDADO_COMPE = 'LIQUIDADO COMPE';
    case LIQUIDADO_PIX = 'LIQUIDADO PIX';
    case LIQUIDADO_CHEQUE = 'LIQUIDADO CHEQUE';
    case BAIXADO_POR_SOLICITACAO = 'BAIXADO POR SOLICITACAO';
    case PROTESTADO = 'PROTESTADO';
    case EM_CARTORIO = 'EM CARTORIO';
    case NEGATIVADO = 'NEGATIVADO';
    case AGUARDANDO_ENTRADA_EM_CARTORIO = 'AGUARDANDO ENTRADA EM CARTORIO';
    case AGUARDANDO_SUSTACAO_DE_CARTORIO = 'AGUARDANDO SUSTACAO DE CARTORIO';
    case REJEITADO = 'REJEITADO';

    public function isLiquidado(): bool
    {
        return str_starts_with($this->value, 'LIQUIDADO');
    }
}

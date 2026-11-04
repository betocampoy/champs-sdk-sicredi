<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca\Dto;

use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\Split\SplitBoleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\EspecieDocumento;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\PeriodoJuros;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoCobranca;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoValor;
use BetoCampoy\Champs\SicrediSdk\Support\Valor;

/**
 * Dados para cadastrar um boleto. Recusa aqui o que o Sicredi aceitaria e
 * resolveria de um jeito silencioso ou recusaria depois (ver regras no construtor).
 */
final class NovoBoleto
{
    /**
     * @param list<string> $informativos até 5, com até 80 caracteres cada
     * @param list<string> $mensagens até 4, com até 80 caracteres cada
     * @param list<float|string> $valoresDesconto até 3 descontos escalonados, na ordem
     * @param list<\DateTimeInterface> $datasDesconto datas limite dos descontos, na mesma ordem
     */
    public function __construct(
        public readonly TipoCobranca $tipoCobranca,
        public readonly EspecieDocumento $especieDocumento,
        public readonly \DateTimeInterface $dataVencimento,
        public readonly float|string $valor,
        public readonly string $seuNumero,
        public readonly Pagador $pagador,
        public readonly ?string $nossoNumero = null,
        public readonly ?string $idTituloEmpresa = null,
        public readonly ?BeneficiarioFinal $beneficiarioFinal = null,
        public readonly ?int $diasProtestoAuto = null,
        public readonly ?int $diasNegativacaoAuto = null,
        public readonly ?int $validadeAposVencimento = null,
        public readonly ?TipoValor $tipoDesconto = null,
        public readonly array $valoresDesconto = [],
        public readonly array $datasDesconto = [],
        public readonly float|string|null $descontoAntecipado = null,
        public readonly ?TipoValor $tipoJuros = null,
        public readonly ?PeriodoJuros $periodoJuros = null,
        public readonly float|string|null $juros = null,
        public readonly ?\DateTimeInterface $dataInicioJuros = null,
        public readonly ?TipoValor $tipoMulta = null,
        public readonly float|string|null $multa = null,
        public readonly ?\DateTimeInterface $dataInicioMulta = null,
        public readonly array $informativos = [],
        public readonly array $mensagens = [],
        public readonly ?SplitBoleto $split = null,
    ) {
        if ($seuNumero === '' || mb_strlen($seuNumero) > 10) {
            throw new \InvalidArgumentException('Seu número deve ter de 1 a 10 caracteres.');
        }
        if ($idTituloEmpresa !== null && ($idTituloEmpresa === '' || mb_strlen($idTituloEmpresa) > 25)) {
            throw new \InvalidArgumentException('idTituloEmpresa deve ter de 1 a 25 caracteres.');
        }
        if ($nossoNumero !== null && !preg_match('/^\d{9}$/', $nossoNumero)) {
            throw new \InvalidArgumentException('Nosso número deve ter 9 dígitos.');
        }

        // O Sicredi transforma em boleto tradicional, sem QR Code e sem avisar.
        if ($tipoCobranca === TipoCobranca::HIBRIDO && ($dataInicioJuros !== null || $dataInicioMulta !== null)) {
            throw new \InvalidArgumentException('Boleto híbrido não aceita dataInicioJuros nem dataInicioMulta: o Sicredi o registraria sem QR Code.');
        }
        if ($juros !== null && $tipoJuros === null) {
            throw new \InvalidArgumentException('Informe tipoJuros junto com os juros.');
        }
        if ($tipoJuros === TipoValor::PERCENTUAL && $periodoJuros === null) {
            throw new \InvalidArgumentException('Juros percentual exige o período (DIARIO ou MENSAL).');
        }
        if ($multa !== null && $tipoMulta === null) {
            throw new \InvalidArgumentException('Informe tipoMulta junto com a multa.');
        }

        if ($diasProtestoAuto !== null && $diasNegativacaoAuto !== null) {
            throw new \InvalidArgumentException('Protesto e negativação automáticos são mutuamente exclusivos.');
        }
        foreach ([$diasProtestoAuto, $diasNegativacaoAuto] as $dias) {
            if ($dias !== null && ($dias < 3 || $dias > 99)) {
                throw new \InvalidArgumentException('Dias de protesto ou negativação automáticos devem ser de 3 a 99.');
            }
        }
        if (($diasProtestoAuto !== null || $diasNegativacaoAuto !== null) && !$pagador->temEnderecoCompleto()) {
            throw new \InvalidArgumentException('Protesto ou negativação exige o endereço completo do pagador.');
        }

        if ($descontoAntecipado !== null && $valoresDesconto !== []) {
            throw new \InvalidArgumentException('Desconto antecipado e descontos escalonados são mutuamente exclusivos.');
        }
        if (count($valoresDesconto) > 3 || count($valoresDesconto) !== count($datasDesconto)) {
            throw new \InvalidArgumentException('Informe até 3 descontos, cada um com sua data.');
        }
        if (($valoresDesconto !== [] || $descontoAntecipado !== null) && $tipoDesconto === null) {
            throw new \InvalidArgumentException('Informe tipoDesconto junto com o desconto.');
        }

        self::validarTextos($informativos, 5, 'informativos');
        self::validarTextos($mensagens, 4, 'mensagens');
    }

    /** @return array<string,mixed> corpo do POST /boletos */
    public function toArray(string $codigoBeneficiario): array
    {
        $corpo = [
            'codigoBeneficiario' => $codigoBeneficiario,
            'dataVencimento' => $this->dataVencimento->format('Y-m-d'),
            'especieDocumento' => $this->especieDocumento->value,
            'tipoCobranca' => $this->tipoCobranca->value,
            'seuNumero' => $this->seuNumero,
            'valor' => Valor::paraCobranca($this->valor, 'Valor do boleto'),
            'pagador' => $this->pagador->toArray(),
            'nossoNumero' => $this->nossoNumero,
            'idTituloEmpresa' => $this->idTituloEmpresa,
            'beneficiarioFinal' => $this->beneficiarioFinal?->toArray(),
            'diasProtestoAuto' => $this->diasProtestoAuto,
            'diasNegativacaoAuto' => $this->diasNegativacaoAuto,
            'validadeAposVencimento' => $this->validadeAposVencimento,
            'tipoDesconto' => $this->tipoDesconto?->value,
            'descontoAntecipado' => $this->descontoAntecipado === null ? null : Valor::paraCobranca($this->descontoAntecipado, 'Desconto antecipado'),
            'tipoJuros' => $this->tipoJuros?->value,
            'tipoJurosPercentual' => $this->periodoJuros?->value,
            'juros' => $this->juros === null ? null : Valor::paraCobranca($this->juros, 'Juros'),
            'dataInicioJuros' => $this->dataInicioJuros?->format('Y-m-d'),
            'tipoMulta' => $this->tipoMulta?->value,
            'multa' => $this->multa === null ? null : Valor::paraCobranca($this->multa, 'Multa'),
            'dataInicioMulta' => $this->dataInicioMulta?->format('Y-m-d'),
            'splitBoleto' => $this->split?->toArray(),
        ];

        foreach (array_values($this->valoresDesconto) as $i => $valor) {
            $corpo['valorDesconto' . ($i + 1)] = Valor::paraCobranca($valor, 'Desconto');
            $corpo['dataDesconto' . ($i + 1)] = array_values($this->datasDesconto)[$i]->format('Y-m-d');
        }
        if ($this->informativos !== []) {
            $corpo['informativos'] = array_values($this->informativos);
        }
        if ($this->mensagens !== []) {
            $corpo['mensagens'] = array_values($this->mensagens);
        }

        return array_filter($corpo, static fn ($valor) => $valor !== null);
    }

    private static function validarTextos(array $textos, int $maximoItens, string $campo): void
    {
        if (count($textos) > $maximoItens) {
            throw new \InvalidArgumentException(sprintf('Máximo de %d %s.', $maximoItens, $campo));
        }
        foreach ($textos as $texto) {
            if (mb_strlen((string) $texto) > 80) {
                throw new \InvalidArgumentException(sprintf('Cada item de %s tem no máximo 80 caracteres.', $campo));
            }
        }
    }
}

<?php

declare(strict_types=1);

/**
 * Roteiro de homologação da API de Cobrança no sandbox. Só precisa da x-api-key
 * de sandbox: o restante são os dados de teste publicados pelo Sicredi.
 *
 *   SICREDI_API_KEY=... php examples/homologacao_cobranca.php
 *
 * Responde os "Pontos a validar" do README, inclusive o formato de tipoJuros.
 */

require __DIR__ . '/../vendor/autoload.php';

use BetoCampoy\Champs\SicrediSdk\Cobranca\CobrancaCredentials;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\NovoBoleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\Pagador;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\Ambiente;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\EspecieDocumento;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoCobranca;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoPessoa;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoValor;
use BetoCampoy\Champs\SicrediSdk\Cobranca\SicrediCobrancaClient;
use BetoCampoy\Champs\SicrediSdk\Exceptions\SicrediException;

$apiKey = getenv('SICREDI_API_KEY');
if ($apiKey === false || $apiKey === '') {
    fwrite(STDERR, "Defina SICREDI_API_KEY com a chave de sandbox.\n");
    exit(1);
}

$cobranca = SicrediCobrancaClient::create(CobrancaCredentials::sandbox($apiKey), Ambiente::SANDBOX);
$vencimento = new DateTimeImmutable('+10 days');
$pagador = new Pagador(TipoPessoa::FISICA, '02738306006', 'RODRIGO OLIVEIRA', 'RUA DOUTOR VARGAS 150', 'PORTO ALEGRE', 'RS', '91250000');

$passo = static function (string $nome, callable $acao): mixed {
    try {
        $resultado = $acao();
        echo "[ok]    {$nome}\n";

        return $resultado;
    } catch (SicrediException | InvalidArgumentException $e) {
        echo "[falha] {$nome}: {$e->getMessage()}\n";

        return null;
    }
};

$tradicional = $passo('Cadastrar boleto tradicional (autenticação incluída)', fn () => $cobranca->cadastrarBoleto(
    new NovoBoleto(TipoCobranca::NORMAL, EspecieDocumento::DUPLICATA_MERCANTIL_INDICACAO, $vencimento, '50.00', 'SDK' . date('His'), $pagador),
));
$passo('Cadastrar boleto híbrido', function () use ($cobranca, $vencimento, $pagador) {
    $boleto = $cobranca->cadastrarBoleto(new NovoBoleto(TipoCobranca::HIBRIDO, EspecieDocumento::DUPLICATA_MERCANTIL_INDICACAO, $vencimento, '50.00', 'SDH' . date('His'), $pagador));
    echo '        QR Code: ' . ($boleto->temPix() ? 'sim' : 'não') . "\n";
});
$passo('Enum de juros "A - VALOR" (OpenAPI oficial)', fn () => $cobranca->cadastrarBoleto(
    new NovoBoleto(TipoCobranca::NORMAL, EspecieDocumento::DUPLICATA_MERCANTIL_INDICACAO, $vencimento, '50.00', 'SDJ' . date('His'), $pagador, tipoJuros: TipoValor::VALOR, juros: '0.10'),
));

if ($tradicional !== null) {
    $passo('Consultar boleto', function () use ($cobranca, $tradicional) {
        echo '        Situação: ' . $cobranca->consultarBoleto($tradicional->nossoNumero)->situacaoOriginal . " (o sandbox devolve dados prontos)\n";
    });
    $passo('Imprimir PDF', function () use ($cobranca, $tradicional) {
        echo '        Bytes: ' . strlen($cobranca->imprimirBoleto($tradicional->linhaDigitavel)) . "\n";
    });
    $passo('Alterar vencimento', fn () => $cobranca->alterarVencimento($tradicional->nossoNumero, $vencimento->modify('+5 days')));
    $passo('Baixar boleto', fn () => $cobranca->baixarBoleto($tradicional->nossoNumero));
}
$passo('Liquidados do dia', fn () => $cobranca->liquidadosDoDia(new DateTimeImmutable()));

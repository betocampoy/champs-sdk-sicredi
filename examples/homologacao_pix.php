<?php

declare(strict_types=1);

/**
 * Roteiro de homologação da API Pix. O host e as credenciais de homologação são
 * liberados pelo Sicredi. Sem SICREDI_PIX_HOST, o roteiro se recusa a rodar: em
 * Produção, ele criaria uma cobrança real.
 *
 *   SICREDI_PIX_HOST=https://... SICREDI_PIX_CLIENT_ID=... SICREDI_PIX_CLIENT_SECRET=... \
 *   SICREDI_PIX_CERT=/caminho/cert.pem SICREDI_PIX_KEY=/caminho/key.pem SICREDI_PIX_CHAVE=... \
 *   php examples/homologacao_pix.php
 */

require __DIR__ . '/../vendor/autoload.php';

use BetoCampoy\Champs\SicrediSdk\Exceptions\SicrediException;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\NovaCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\PixCredentials;
use BetoCampoy\Champs\SicrediSdk\Pix\SicrediPixClient;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Periodo;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Txid;

$variaveis = [];
foreach (['HOST', 'CLIENT_ID', 'CLIENT_SECRET', 'CERT', 'KEY', 'CHAVE'] as $nome) {
    $valor = getenv('SICREDI_PIX_' . $nome);
    if ($valor === false || $valor === '') {
        fwrite(STDERR, "Defina SICREDI_PIX_{$nome}.\n");
        exit(1);
    }
    $variaveis[$nome] = $valor;
}
if (rtrim($variaveis['HOST'], '/') === PixCredentials::HOST_PRODUCAO) {
    fwrite(STDERR, "Este roteiro é só para homologação.\n");
    exit(1);
}

$pix = SicrediPixClient::create(new PixCredentials(
    $variaveis['CLIENT_ID'],
    $variaveis['CLIENT_SECRET'],
    $variaveis['CERT'],
    $variaveis['KEY'],
    getenv('SICREDI_PIX_KEY_PASSWORD') ?: null,
    $variaveis['HOST'],
));

try {
    $txid = Txid::gerar();
    $cobranca = $pix->criarCobranca(new NovaCobranca($variaveis['CHAVE'], '1.00', 3600), $txid);
    echo "[ok] Cobrança criada: {$cobranca->txid} ({$cobranca->statusOriginal})\n";
    echo "     Copia e cola: {$cobranca->pixCopiaECola}\n";

    echo '[ok] Consulta: ' . $pix->consultarCobranca($txid)->statusOriginal . "\n";
    echo '[ok] Pix recebidos hoje: ' . $pix->listarPix(Periodo::diaEmBrasilia(new DateTimeImmutable()))->quantidadeTotalDeItens . "\n";
    echo '[ok] Webhooks: ' . count($pix->listarWebhooks()->itens) . "\n";

    $pix->removerCobranca($txid);
    echo "[ok] Cobrança removida\n";
} catch (SicrediException $e) {
    echo "[falha] {$e->getMessage()}\n";
    exit(1);
}

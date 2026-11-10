<?php

declare(strict_types=1);

/**
 * Roteiro de homologação da API Pix. A credencial de homologação sai do Internet
 * Banking; o certificado é o mesmo do Portal do Desenvolvedor, num PFX igual ao
 * que a aplicação guarda no banco pelo champs-certificate (ver README).
 *
 *   SICREDI_PIX_CLIENT_ID=... SICREDI_PIX_CLIENT_SECRET=... \
 *   SICREDI_PIX_PFX=/caminho/sicredi-pix.pfx SICREDI_PIX_PFX_PASSWORD=... \
 *   SICREDI_PIX_CHAVE=... php examples/homologacao_pix.php [evidencia]
 *
 * Sem argumento, percorre as chamadas em /api/v2/cob e /api/v3/cob, porque a
 * documentação diverge, e remove as cobranças criadas.
 *
 * Com `evidencia`, gera os 3 QR Codes pedidos pela cartilha para concluir a
 * homologação e os mantém ativos.
 *
 * Opcionais: SICREDI_PIX_CA, SICREDI_PIX_HOST, SICREDI_PIX_ESCOPOS e, no modo
 * evidencia, SICREDI_PIX_VERSAO_COB (v2 ou v3).
 */

require __DIR__ . '/../vendor/autoload.php';

use BetoCampoy\Champs\Certificate\Exception\InvalidCertificateException;
use BetoCampoy\Champs\Certificate\Service\CertificateOpener;
use BetoCampoy\Champs\Certificate\ValueObject\StoredCertificateData;
use BetoCampoy\Champs\SicrediSdk\Auth\InMemoryTokenStore;
use BetoCampoy\Champs\SicrediSdk\Exceptions\SicrediException;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\NovaCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\PixCredentials;
use BetoCampoy\Champs\SicrediSdk\Pix\SicrediPixClient;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Periodo;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Txid;

$modo = $argv[1] ?? 'percurso';
if (!in_array($modo, ['percurso', 'evidencia'], true)) {
    fwrite(STDERR, "Uso: php examples/homologacao_pix.php [evidencia]\n");
    exit(1);
}

$variaveis = [];
foreach (['CLIENT_ID', 'CLIENT_SECRET', 'PFX', 'PFX_PASSWORD', 'CHAVE'] as $nome) {
    $valor = getenv('SICREDI_PIX_' . $nome);
    if ($valor === false || $valor === '') {
        fwrite(STDERR, "Defina SICREDI_PIX_{$nome}.\n");
        exit(1);
    }
    $variaveis[$nome] = $valor;
}

$host = getenv('SICREDI_PIX_HOST') ?: PixCredentials::HOST_HOMOLOGACAO;
if (rtrim($host, '/') === PixCredentials::HOST_PRODUCAO) {
    fwrite(STDERR, "Este roteiro é só para homologação.\n");
    exit(1);
}

$pfx = @file_get_contents($variaveis['PFX']);
if ($pfx === false) {
    fwrite(STDERR, "Não foi possível ler SICREDI_PIX_PFX.\n");
    exit(1);
}

try {
    $certificado = (new CertificateOpener())->open(new StoredCertificateData($pfx, $variaveis['PFX_PASSWORD']));
} catch (InvalidCertificateException $e) {
    fwrite(STDERR, "Não foi possível abrir o PFX: confira o arquivo e a senha.\n");
    exit(1);
}
unset($pfx);
echo 'Certificado: ' . count($certificado->getExtraCertificates()) . " certificado(s) de cadeia no PFX\n";

// Pede só o que o roteiro usa: um escopo não liberado faz o token falhar com 400.
$escopos = getenv('SICREDI_PIX_ESCOPOS') ?: 'cob.write cob.read pix.read webhook.read';
$tokens = new InMemoryTokenStore();

$cliente = static function (string $versao) use ($certificado, $variaveis, $host, $escopos, $tokens): SicrediPixClient {
    try {
        $credenciais = PixCredentials::fromCertificate(
            $certificado,
            $variaveis['CLIENT_ID'],
            $variaveis['CLIENT_SECRET'],
            $host,
            $escopos,
            getenv('SICREDI_PIX_CA') ?: null,
            $versao,
        );
    } catch (InvalidArgumentException $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }

    return SicrediPixClient::create($credenciais, $tokens);
};

if ($modo === 'evidencia') {
    // A cartilha pede validade acima de 48h e valor entre R$ 10,00 e R$ 100,00.
    $pix = $cliente(getenv('SICREDI_PIX_VERSAO_COB') ?: 'v2');
    $codigos = [];

    try {
        foreach (['10.00', '15.00', '20.00'] as $valor) {
            $cobranca = $pix->criarCobranca(new NovaCobranca($variaveis['CHAVE'], $valor, 72 * 3600), Txid::gerar());
            echo "[ok] Cobrança de R$ {$valor}: {$cobranca->txid} ({$cobranca->statusOriginal})\n";
            $codigos[] = (string) $cobranca->pixCopiaECola;
        }
    } catch (SicrediException $e) {
        echo "[falha] {$e->getMessage()}\n";
        exit(1);
    }

    echo "\nEnvie os 3 códigos completos para integracoes_pix@sicredi.com.br,\n";
    echo "com o assunto: Testes Homologação CNPJ XXXXXXXX\n\n";
    echo implode("\n\n", $codigos) . "\n";
    exit(0);
}

$aprovadas = 0;
foreach (['v2', 'v3'] as $versao) {
    echo "--- /api/{$versao}/cob\n";
    $pix = $cliente($versao);

    try {
        $txid = Txid::gerar();
        $cobranca = $pix->criarCobranca(new NovaCobranca($variaveis['CHAVE'], '1.00', 3600), $txid);
        echo "[ok] Cobrança criada: {$cobranca->txid} ({$cobranca->statusOriginal})\n";
        echo '[ok] Copia e cola: ' . ($cobranca->pixCopiaECola === null ? 'não veio' : 'veio') . "\n";

        echo '[ok] Consulta: ' . $pix->consultarCobranca($txid)->statusOriginal . "\n";

        $pix->removerCobranca($txid);
        echo "[ok] Cobrança removida\n";
        $aprovadas++;
    } catch (SicrediException $e) {
        echo "[falha] {$e->getMessage()}\n";
    }
}

echo "--- Demais chamadas\n";
try {
    echo '[ok] Pix recebidos hoje: ' . $pix->listarPix(Periodo::diaEmBrasilia(new DateTimeImmutable()))->quantidadeTotalDeItens . "\n";
    echo '[ok] Webhooks: ' . count($pix->listarWebhooks()->itens) . "\n";
} catch (SicrediException $e) {
    echo "[falha] {$e->getMessage()}\n";
}

exit($aprovadas > 0 ? 0 : 1);

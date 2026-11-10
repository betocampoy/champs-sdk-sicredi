<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix\Support;

/**
 * O cURL só lê o certificado do mTLS de arquivo. Quando ele vem do banco, este
 * objeto grava o certificado e a chave em arquivos temporários e os apaga ao ser
 * destruído, como o champs-fiscal faz na NFS-e.
 */
final class CertificadoTemporario
{
    public readonly string $certificadoPath;

    public readonly string $chavePrivadaPath;

    /** @param list<string> $cadeia certificados intermediários, enviados junto com o do cliente */
    public function __construct(
        #[\SensitiveParameter]
        string $certificadoPem,
        #[\SensitiveParameter]
        string $chavePrivadaPem,
        array $cadeia = [],
    ) {
        if (!openssl_x509_check_private_key($certificadoPem, $chavePrivadaPem)) {
            throw new \InvalidArgumentException('A chave privada não corresponde ao certificado.');
        }

        $this->certificadoPath = self::gravar('sicredi_pix_cert_', implode("\n", [trim($certificadoPem), ...array_map('trim', $cadeia)]) . "\n");
        $this->chavePrivadaPath = self::gravar('sicredi_pix_key_', $chavePrivadaPem);
    }

    public function __destruct()
    {
        foreach ([$this->certificadoPath ?? null, $this->chavePrivadaPath ?? null] as $path) {
            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
        }
    }

    private static function gravar(string $prefixo, string $conteudo): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefixo);
        if ($path === false) {
            throw new \RuntimeException('Não foi possível criar o arquivo temporário do certificado.');
        }

        // Restringe o acesso antes de gravar a chave.
        @chmod($path, 0600);
        if (file_put_contents($path, $conteudo) === false) {
            @unlink($path);
            throw new \RuntimeException('Não foi possível gravar o arquivo temporário do certificado.');
        }

        return $path;
    }
}

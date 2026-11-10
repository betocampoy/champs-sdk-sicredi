<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix;

use BetoCampoy\Champs\Certificate\ValueObject\OpenedCertificateData;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\CertificadoTemporario;

/**
 * Credenciais da API Pix: Client ID/Secret e certificado mTLS em PEM, de UMA
 * conta. Cada ambiente tem a sua credencial: a de produção sai do Portal do
 * Desenvolvedor, e a de homologação, do Internet Banking. Os escopos dependem da
 * modalidade contratada, e pedir um escopo não habilitado faz o token falhar com 400.
 *
 * `$versaoCobranca` existe porque a documentação diverge: o guia técnico e a
 * collection usam `/api/v3/cob`, e a cartilha de homologação, `/api/v2/cob`.
 *
 * Com o certificado guardado no banco pelo champs-certificate, use
 * `fromCertificate()`: não é preciso manter arquivo de certificado no servidor.
 */
final class PixCredentials
{
    public const HOST_PRODUCAO = 'https://api-pix.sicredi.com.br';

    public const HOST_HOMOLOGACAO = 'https://api-pix-h.sicredi.com.br';

    public const ESCOPOS_PADRAO = 'cob.write cob.read cobv.write cobv.read pix.read pix.write webhook.read webhook.write';

    public readonly string $host;

    /** Mantém vivos os arquivos temporários enquanto as credenciais existirem. */
    private ?CertificadoTemporario $certificadoTemporario = null;

    /**
     * Certificado aberto pelo champs-certificate (PFX com o certificado, a chave e,
     * de preferência, a cadeia do Sicredi).
     */
    public static function fromCertificate(
        OpenedCertificateData $certificado,
        string $clientId,
        #[\SensitiveParameter]
        string $clientSecret,
        string $host = self::HOST_PRODUCAO,
        string $escopos = self::ESCOPOS_PADRAO,
        ?string $caFile = null,
        string $versaoCobranca = 'v2',
    ): self {
        $arquivos = new CertificadoTemporario(
            $certificado->getCertificate(),
            $certificado->getPrivateKey(),
            array_values(array_filter($certificado->getExtraCertificates(), 'is_string')),
        );

        $credenciais = new self(
            $clientId,
            $clientSecret,
            $arquivos->certificadoPath,
            $arquivos->chavePrivadaPath,
            null,
            $host,
            $escopos,
            $caFile,
            $versaoCobranca,
        );
        $credenciais->certificadoTemporario = $arquivos;

        return $credenciais;
    }

    public function __construct(
        public readonly string $clientId,
        #[\SensitiveParameter]
        public readonly string $clientSecret,
        public readonly string $certificadoPath,
        public readonly string $chavePrivadaPath,
        #[\SensitiveParameter]
        public readonly ?string $senhaChavePrivada = null,
        string $host = self::HOST_PRODUCAO,
        public readonly string $escopos = self::ESCOPOS_PADRAO,
        public readonly ?string $caFile = null,
        public readonly string $versaoCobranca = 'v2',
    ) {
        $this->host = rtrim($host, '/');
        if ($clientId === '' || $clientSecret === '') {
            throw new \InvalidArgumentException('Client ID e Client Secret são obrigatórios.');
        }
        if ($certificadoPath === '' || $chavePrivadaPath === '') {
            throw new \InvalidArgumentException('A API Pix exige certificado e chave privada (mTLS).');
        }
        if (!str_starts_with(strtolower($this->host), 'https://')) {
            throw new \InvalidArgumentException('Host da API Pix deve ser HTTPS.');
        }
        if (trim($escopos) === '') {
            throw new \InvalidArgumentException('Informe ao menos um escopo.');
        }
        if (!in_array($versaoCobranca, ['v2', 'v3'], true)) {
            throw new \InvalidArgumentException('Versão da cobrança imediata deve ser v2 ou v3.');
        }
    }

    /** @return array{cert:string, key:string, passphrase:?string, caFile:?string} */
    public function mtls(): array
    {
        return [
            'cert' => $this->certificadoPath,
            'key' => $this->chavePrivadaPath,
            'passphrase' => $this->senhaChavePrivada,
            'caFile' => $this->caFile,
        ];
    }

    public function __debugInfo(): array
    {
        return [
            'clientId' => $this->clientId,
            'clientSecret' => '***',
            'certificadoPath' => $this->certificadoPath,
            'chavePrivadaPath' => $this->chavePrivadaPath,
            'senhaChavePrivada' => $this->senhaChavePrivada === null ? null : '***',
            'host' => $this->host,
            'escopos' => $this->escopos,
            'versaoCobranca' => $this->versaoCobranca,
        ];
    }
}

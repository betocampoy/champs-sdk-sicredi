<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix;

/**
 * Credenciais da API Pix: Client ID/Secret e certificado mTLS em PEM, de UMA
 * conta. O host de homologação não é público: quem informa é o Sicredi, na
 * liberação do acesso. Os escopos dependem da modalidade contratada, e pedir um
 * escopo não habilitado faz o token falhar com 400.
 */
final class PixCredentials
{
    public const HOST_PRODUCAO = 'https://api-pix.sicredi.com.br';

    public const ESCOPOS_PADRAO = 'cob.write cob.read cobv.write cobv.read pix.read pix.write webhook.read webhook.write';

    public readonly string $host;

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
        ];
    }
}

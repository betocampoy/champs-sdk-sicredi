<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Tests\Pix;

use BetoCampoy\Champs\Certificate\CertificateFactory;
use BetoCampoy\Champs\Certificate\Service\CertificateOpener;
use BetoCampoy\Champs\Certificate\ValueObject\OpenedCertificateData;
use BetoCampoy\Champs\Certificate\ValueObject\StoredCertificateData;
use BetoCampoy\Champs\SicrediSdk\Pix\PixCredentials;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\CertificadoTemporario;
use PHPUnit\Framework\TestCase;

/**
 * Os fixtures são certificados de teste, gerados só para estes testes. O PFX
 * imita o do Sicredi: certificado com `serialNumber=urn:cpfcnpj:...` e a cadeia.
 */
final class CertificadoDoBancoTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../Fixtures/';

    private function abrirPfx(): OpenedCertificateData
    {
        return (new CertificateOpener())->open(
            new StoredCertificateData((string) file_get_contents(self::FIXTURES . 'cliente.pfx'), 'teste'),
        );
    }

    public function testFromCertificateGravaCertificadoComCadeiaEChaveEmArquivosTemporarios(): void
    {
        $credenciais = PixCredentials::fromCertificate($this->abrirPfx(), 'cliente', 'segredo', PixCredentials::HOST_HOMOLOGACAO);
        $mtls = $credenciais->mtls();

        $certificado = (string) file_get_contents($mtls['cert']);
        self::assertSame(2, substr_count($certificado, 'BEGIN CERTIFICATE'));
        self::assertTrue(openssl_x509_check_private_key($certificado, (string) file_get_contents($mtls['key'])));
        self::assertNull($mtls['passphrase']);
        self::assertSame(PixCredentials::HOST_HOMOLOGACAO, $credenciais->host);

        unset($credenciais);

        self::assertFileDoesNotExist($mtls['cert']);
        self::assertFileDoesNotExist($mtls['key']);
    }

    public function testChaveDeOutroCertificadoERecusadaAntesDeChamarOSicredi(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('não corresponde');

        new CertificadoTemporario(
            (string) file_get_contents(self::FIXTURES . 'cliente.pem'),
            (string) file_get_contents(self::FIXTURES . 'outra.key'),
        );
    }

    public function testChampsCertificateLeOCnpjDoCertificadoDoSicredi(): void
    {
        $info = CertificateFactory::makeReader()->readFromPfxContent((string) file_get_contents(self::FIXTURES . 'cliente.pfx'), 'teste');

        self::assertSame('12345678000195', $info->document);
        self::assertNotNull($info->validUntil);
    }
}

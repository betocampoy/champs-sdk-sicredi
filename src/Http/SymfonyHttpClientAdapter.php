<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Http;

use BetoCampoy\Champs\SicrediSdk\Contracts\HttpClientAdapterInterface;
use BetoCampoy\Champs\SicrediSdk\Exceptions\TransportException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface as SymfonyHttpClient;

final class SymfonyHttpClientAdapter implements HttpClientAdapterInterface
{
    /**
     * O firewall da borda do Sicredi (homologação do Pix, 2026-11-09) devolve "Access Denied" em HTML
     * para o User-Agent padrão do Symfony ("Symfony HttpClient (Curl)"), antes do mTLS e das
     * credenciais: parece erro de certificado, mas não é. Com um User-Agent próprio, a chamada chega
     * à API.
     */
    public const USER_AGENT = 'champs-sdk-sicredi/0.1 (+https://github.com/betocampoy/champs-sdk-sicredi)';

    public function __construct(
        private ?SymfonyHttpClient $client = null,
        private readonly string $userAgent = self::USER_AGENT,
    ) {}

    public function request(string $method, string $url, array $options = []): array
    {
        $client = $this->client ??= HttpClient::create();

        $requestOptions = [
            'headers' => ($options['headers'] ?? []) + ['User-Agent' => $this->userAgent],
            'timeout' => $options['timeout'] ?? 30,
        ];
        if (array_key_exists('json', $options)) {
            $requestOptions['json'] = $options['json'];
        }
        if (array_key_exists('form', $options)) {
            $requestOptions['body'] = $options['form'];
        }
        if (isset($options['mtls'])) {
            $requestOptions['local_cert'] = $options['mtls']['cert'];
            $requestOptions['local_pk'] = $options['mtls']['key'];
            if (($options['mtls']['passphrase'] ?? null) !== null) {
                $requestOptions['passphrase'] = $options['mtls']['passphrase'];
            }
            if (($options['mtls']['caFile'] ?? null) !== null) {
                $requestOptions['cafile'] = $options['mtls']['caFile'];
            }
        }

        try {
            $response = $client->request($method, $url, $requestOptions);

            return [
                'status' => $response->getStatusCode(),
                'headers' => $response->getHeaders(false),
                'body' => $response->getContent(false),
            ];
        } catch (TransportExceptionInterface $e) {
            // Sem a URL completa nem os headers: a mensagem pode ir para o log da aplicação.
            throw new TransportException(
                sprintf('Falha ao falar com o Sicredi (%s %s): %s', $method, (string) parse_url($url, PHP_URL_PATH), $e->getMessage()),
                previous: $e,
            );
        }
    }
}

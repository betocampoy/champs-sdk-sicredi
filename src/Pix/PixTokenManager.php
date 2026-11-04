<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Pix;

use BetoCampoy\Champs\SicrediSdk\Auth\AccessToken;
use BetoCampoy\Champs\SicrediSdk\Contracts\HttpClientAdapterInterface;
use BetoCampoy\Champs\SicrediSdk\Contracts\TokenStoreInterface;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ApiException;
use BetoCampoy\Champs\SicrediSdk\Http\ResponseErrors;

/**
 * OAuth2 client_credentials sobre mTLS. Reaproveitar o token não é só economia:
 * o Sicredi avisa que gerar tokens em excesso pode causar bloqueio temporário.
 */
final class PixTokenManager
{
    /** @var \Closure(): int */
    private readonly \Closure $now;

    /** @param (\Closure(): int)|null $now */
    public function __construct(
        private readonly PixCredentials $credentials,
        private readonly HttpClientAdapterInterface $http,
        private readonly TokenStoreInterface $store,
        private readonly float $timeout = 30.0,
        ?\Closure $now = null,
    ) {
        $this->now = $now ?? time(...);
    }

    public function accessToken(): string
    {
        $token = $this->store->get($this->key());
        if ($token !== null && $token->isValid(($this->now)())) {
            return $token->accessToken;
        }

        $response = $this->http->request('POST', $this->credentials->host . '/oauth/token', [
            'headers' => [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Authorization' => 'Basic ' . base64_encode($this->credentials->clientId . ':' . $this->credentials->clientSecret),
            ],
            'form' => ['grant_type' => 'client_credentials', 'scope' => $this->credentials->escopos],
            'mtls' => $this->credentials->mtls(),
            'timeout' => $this->timeout,
        ]);

        ResponseErrors::throwIfError($response);

        $data = ResponseErrors::decode($response);
        if (!isset($data['access_token']) || !is_string($data['access_token']) || $data['access_token'] === '') {
            // O corpo não entra na exceção: poderia conter segredo.
            throw new ApiException('Sicredi não devolveu o access_token do Pix.', $response['status']);
        }

        $now = ($this->now)();
        $token = AccessToken::fromResponse($data, $now);
        $this->store->save($this->key(), $token, max(1, $token->expiresAt - $now));

        return $token->accessToken;
    }

    public function invalidate(): void
    {
        $this->store->delete($this->key());
    }

    /** O hash inclui o segredo e os escopos para que trocar um deles nunca reaproveite token antigo. */
    private function key(): string
    {
        return 'champs_sicredi_pix_token_' . hash('sha256', implode('|', [
            $this->credentials->host,
            $this->credentials->clientId,
            $this->credentials->clientSecret,
            $this->credentials->escopos,
        ]));
    }
}

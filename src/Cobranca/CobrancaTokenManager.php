<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Cobranca;

use BetoCampoy\Champs\SicrediSdk\Contracts\HttpClientAdapterInterface;
use BetoCampoy\Champs\SicrediSdk\Contracts\TokenStoreInterface;
use BetoCampoy\Champs\SicrediSdk\Auth\AccessToken;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\Ambiente;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ApiException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\AuthenticationException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ValidationException;
use BetoCampoy\Champs\SicrediSdk\Http\ResponseErrors;

/**
 * Ciclo de vida do token definido pelo Sicredi: reaproveita o access_token até
 * expirar, renova com o refresh_token e só repete o login quando o refresh
 * também expirou ou foi recusado.
 */
final class CobrancaTokenManager
{
    private const PATH = '/auth/openapi/token';

    /** @var \Closure(): int */
    private readonly \Closure $now;

    /** @param (\Closure(): int)|null $now */
    public function __construct(
        private readonly CobrancaCredentials $credentials,
        private readonly Ambiente $ambiente,
        private readonly HttpClientAdapterInterface $http,
        private readonly TokenStoreInterface $store,
        private readonly float $timeout = 30.0,
        ?\Closure $now = null,
    ) {
        $this->now = $now ?? time(...);
    }

    public function accessToken(): string
    {
        $now = ($this->now)();
        $token = $this->store->get($this->key());

        if ($token !== null && $token->isValid($now)) {
            return $token->accessToken;
        }

        if ($token !== null && $token->canRefresh($now)) {
            try {
                return $this->requestToken([
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $token->refreshToken,
                ]);
            } catch (AuthenticationException | ValidationException) {
                // Refresh recusado (ex.: outro processo já renovou): cai para o login.
            }
        }

        return $this->requestToken([
            'grant_type' => 'password',
            'username' => $this->credentials->username(),
            'password' => $this->credentials->codigoAcesso,
            'scope' => 'cobranca',
        ]);
    }

    public function invalidate(): void
    {
        $this->store->delete($this->key());
    }

    /** @param array<string,string> $form */
    private function requestToken(#[\SensitiveParameter] array $form): string
    {
        $response = $this->http->request('POST', $this->ambiente->baseUrl() . self::PATH, [
            'headers' => [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'x-api-key' => $this->credentials->apiKey,
                'context' => 'COBRANCA',
            ],
            'form' => $form,
            'timeout' => $this->timeout,
        ]);

        ResponseErrors::throwIfError($response);

        $data = ResponseErrors::decode($response);
        if (!isset($data['access_token']) || !is_string($data['access_token']) || $data['access_token'] === '') {
            // O corpo não entra na exceção: poderia conter segredo.
            throw new ApiException('Sicredi não devolveu o access_token.', $response['status']);
        }

        $now = ($this->now)();
        $token = AccessToken::fromResponse($data, $now);
        $this->store->save($this->key(), $token, max(1, max($token->expiresAt, $token->refreshExpiresAt) - $now));

        return $token->accessToken;
    }

    /** O hash inclui os segredos para que trocar uma credencial nunca reaproveite token antigo. */
    private function key(): string
    {
        return 'champs_sicredi_token_' . hash('sha256', implode('|', [
            $this->ambiente->value,
            $this->credentials->apiKey,
            $this->credentials->username(),
            $this->credentials->codigoAcesso,
        ]));
    }
}

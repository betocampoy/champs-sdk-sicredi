<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Contracts;

use BetoCampoy\Champs\SicrediSdk\Exceptions\TransportException;

/**
 * Isola o SDK do client HTTP concreto (mesmo desenho dos outros SDKs champs).
 * A implementação padrão usa symfony/http-client; testes usam um fake.
 */
interface HttpClientAdapterInterface
{
    /**
     * @param array{
     *     headers?:array<string,string>,
     *     json?:mixed,
     *     form?:array<string,string>,
     *     timeout?:float|null,
     *     mtls?:array{cert:string, key:string, passphrase?:string|null, caFile?:string|null}
     * } $options
     * @return array{status:int, headers:array<string,string|array>, body:string}
     *
     * @throws TransportException quando não foi possível falar com o Sicredi (rede, timeout, DNS, TLS)
     */
    public function request(string $method, string $url, array $options = []): array;
}

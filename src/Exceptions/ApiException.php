<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Exceptions;

/** O Sicredi respondeu com erro (4xx/5xx) ou com uma resposta inesperada. */
class ApiException extends SicrediException
{
    public function __construct(
        string $message,
        private readonly int $httpStatus,
        private readonly string $responseBody = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getResponseBody(): string
    {
        return $this->responseBody;
    }
}

<?php

declare(strict_types=1);

namespace BetoCampoy\Champs\SicrediSdk\Http;

use BetoCampoy\Champs\SicrediSdk\Exceptions\ApiException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\AuthenticationException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\BusinessRuleException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ForbiddenException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\NotFoundException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\RateLimitException;
use BetoCampoy\Champs\SicrediSdk\Exceptions\ValidationException;

/** Traduz a resposta de erro do Sicredi para a exceção do SDK. */
final class ResponseErrors
{
    /** @param array{status:int, body:string} $response */
    public static function throwIfError(array $response): void
    {
        $status = $response['status'];
        if ($status < 400) {
            return;
        }

        $message = sprintf('Sicredi respondeu %d: %s', $status, self::message($response['body']));

        throw match ($status) {
            400 => new ValidationException($message, $status, $response['body']),
            401 => new AuthenticationException($message, $status, $response['body']),
            403 => new ForbiddenException($message, $status, $response['body']),
            404 => new NotFoundException($message, $status, $response['body']),
            422 => new BusinessRuleException($message, $status, $response['body']),
            429 => new RateLimitException($message, $status, $response['body']),
            default => new ApiException($message, $status, $response['body']),
        };
    }

    /**
     * @param array{status:int, body:string} $response
     * @return array<mixed>
     */
    public static function decode(array $response): array
    {
        if ($response['body'] === '') {
            return [];
        }

        $data = json_decode($response['body'], true);
        if (!is_array($data)) {
            throw new ApiException('Sicredi devolveu uma resposta que não é JSON.', $response['status'], $response['body']);
        }

        return $data;
    }

    private static function message(string $body): string
    {
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return $body === '' ? 'sem detalhe' : mb_substr($body, 0, 500);
        }

        $message = 'sem detalhe';
        foreach (['message', 'mensagem', 'error_description', 'detail', 'title', 'error'] as $key) {
            if (isset($data[$key]) && is_string($data[$key]) && $data[$key] !== '') {
                $message = $data[$key];
                break;
            }
        }

        // Erros do Pix (RFC 7807) detalham o campo recusado em `violacoes`.
        $violacoes = [];
        foreach (is_array($data['violacoes'] ?? null) ? $data['violacoes'] : [] as $violacao) {
            if (is_array($violacao) && isset($violacao['razao']) && is_string($violacao['razao'])) {
                $violacoes[] = $violacao['razao'];
            }
        }

        return $violacoes === [] ? $message : $message . ' (' . implode('; ', $violacoes) . ')';
    }
}

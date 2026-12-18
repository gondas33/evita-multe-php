<?php

declare(strict_types=1);

namespace EvitaMulte;

/**
 * A lookup that did not return data. $error is the API's errore.codice, for example:
 * targa_non_valida, targa_non_trovata, targa_ambigua, chiave_non_valida, crediti_insufficienti,
 * troppe_richieste, fonte_non_disponibile, network_error. Errors cost no credits.
 */
class ApiException extends \RuntimeException
{
    /** @param array<string, mixed> $body */
    public function __construct(
        public readonly string $error,
        string $message,
        public readonly int $httpStatus = 0,
        public readonly array $body = [],
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $httpStatus);
    }
}

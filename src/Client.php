<?php

declare(strict_types=1);

namespace EvitaMulte;

/**
 * Client for the Evita Multe API (https://api.evita-multe.it/v1): Italian vehicle data by license plate.
 *
 *     $api = new Client('em_live_...');
 *     $rca = $api->insurance('AB123CD');
 *     echo $rca['dati']['stato'], ' ', $rca['dati']['scadenza_polizza'];
 *
 * Every method returns the decoded JSON answer (successo, dati, addebito, ...) or throws ApiException.
 */
final class Client
{
    public const DEFAULT_BASE_URL = 'https://api.evita-multe.it/v1';

    /** Balance after the last lookup (addebito.saldo); null before the first one. */
    private ?int $balance = null;

    /** Was the last answer from the sandbox (em_test_ key)? */
    private bool $sandbox = false;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl = self::DEFAULT_BASE_URL,
        private readonly int $timeout = 95,
    ) {
        if (!preg_match('/^em_(live|test)_[A-Za-z0-9]+$/', $apiKey)) {
            throw new \InvalidArgumentException('An Evita Multe key starts with em_live_ or em_test_. Get one free at https://api.evita-multe.it/portal/signup?lang=en');
        }
    }

    /** Motor insurance (RCA): status, insurer, policy number, expiry, end of grace period. 1 credit. */
    public function insurance(string $plate, ?string $type = null): array
    {
        return $this->get('/assicurazione/' . self::plate($plate), ['tipo' => $type]);
    }

    /** Inspections since June 2018 with date, result and km; next due date; anomalia_km. 2 credits. */
    public function inspections(string $plate, ?string $type = null, ?int $interval = null): array
    {
        return $this->get('/revisione/' . self::plate($plate), ['tipo' => $type, 'cadenza' => $interval]);
    }

    /** Vehicle type, Euro class, novice-driver eligibility. 1 credit. */
    public function vehicle(string $plate, ?string $type = null): array
    {
        return $this->get('/veicolo/' . self::plate($plate), ['tipo' => $type]);
    }

    /** Road tax (beta). $region: a region name or id, or 'auto' to try every region. 1 credit. */
    public function roadTax(string $plate, string $region = 'auto', ?string $type = null): array
    {
        return $this->get('/bollo/' . self::plate($plate), ['regione' => $region, 'tipo' => $type]);
    }

    /** Vehicle, insurance and inspections in one call; road tax too when $region is given. At most 3 credits. */
    public function full(string $plate, ?string $region = null, ?string $type = null): array
    {
        return $this->get('/completo/' . self::plate($plate), ['regione' => $region, 'tipo' => $type]);
    }

    /** Technical data from a VIN (11-17 characters), Italy and the rest of Europe. 1 credit. */
    public function vin(string $vin): array
    {
        return $this->get('/veicolo-vin/' . rawurlencode(strtoupper(trim($vin))));
    }

    /** Balance, rate limit and last 30 days of usage. Free. */
    public function account(): array
    {
        return $this->get('/account');
    }

    public function balance(): ?int
    {
        return $this->balance;
    }

    public function isSandbox(): bool
    {
        return $this->sandbox;
    }

    /** Uppercase, without spaces, dots or hyphens. */
    public static function plate(string $plate): string
    {
        $p = strtoupper((string) preg_replace('/[\s.\-]+/', '', $plate));
        if (!preg_match('/^[A-Z0-9]{4,10}$/', $p)) {
            // Checked here so an obviously wrong plate never reaches the API.
            throw new ApiException('targa_non_valida', 'Invalid plate format: ' . $plate, 400);
        }
        return $p;
    }

    /** @param array<string, scalar|null> $query */
    private function get(string $path, array $query = []): array
    {
        $query = array_filter($query, fn($v) => $v !== null && $v !== '');
        $url = rtrim($this->baseUrl, '/') . $path . ($query ? '?' . http_build_query($query) : '');
        $headers = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey, 'Accept: application/json'],
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => 'evita-multe-php/1.0',
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$headers): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new ApiException('network_error', 'Could not reach the API: ' . $curlError);
        }
        $data = json_decode((string) $body, true);
        if (!is_array($data)) {
            throw new ApiException('network_error', 'Unexpected answer from the API (HTTP ' . $status . ').', $status);
        }
        $this->sandbox = ($headers['x-evita-sandbox'] ?? '') === '1';
        if (isset($data['addebito']['saldo'])) {
            $this->balance = (int) $data['addebito']['saldo'];
        }
        if ($status !== 200 || ($data['successo'] ?? false) !== true) {
            throw new ApiException(
                (string) ($data['errore']['codice'] ?? 'http_' . $status),
                (string) ($data['errore']['messaggio'] ?? 'HTTP ' . $status),
                $status,
                $data,
                isset($headers['retry-after']) ? (int) $headers['retry-after'] : null,
            );
        }
        return $data;
    }
}

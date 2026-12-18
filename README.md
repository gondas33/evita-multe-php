# evita-multe-php

PHP client for the [Evita Multe API](https://evita-multe.it/en/italian-license-plate-api): vehicle data for Italian license plates. No dependencies beyond curl and json.

- Motor insurance (RCA) status, insurer, policy number and expiry
- Inspection (revisione) history since June 2018 with odometer readings, and a flag when the mileage went down
- Vehicle type and Euro emission class
- Road tax (bollo, beta)
- Technical data from a VIN, Italy and the rest of Europe

## Install

```bash
composer config repositories.evita-multe vcs https://github.com/gondas33/evita-multe-php
composer require gondas33/evita-multe-php:dev-main
```

Or copy the two files in `src/` and require them.

## Get a key

Sign up free at [api.evita-multe.it/portal/signup](https://api.evita-multe.it/portal/signup?lang=en&src=php), no card. After you confirm your email you get:

- an `em_test_...` key: the same sample vehicle for every plate, no credits used
- an `em_live_...` key with 20 free credits for real data

## Use

```php
use EvitaMulte\{Client, ApiException};

$api = new Client('em_live_YOUR_KEY');

try {
    $rca = $api->insurance('AB123CD');                    // 1 credit
    echo $rca['dati']['stato'], ' until ', $rca['dati']['scadenza_polizza'], PHP_EOL;

    $rev = $api->inspections('AB123CD');                  // 2 credits
    if (!empty($rev['dati']['anomalia_km'])) {
        echo 'The odometer went down between two inspections', PHP_EOL;
    }

    $all = $api->full('AB123CD', 'lombardia');            // up to 3 credits, road tax included
    $car = $api->vin('ZFA31200000123456');                // 1 credit
    echo 'Credits left: ', $api->balance(), PHP_EOL;
} catch (ApiException $e) {
    // $e->error is the API code: targa_non_trovata, crediti_insufficienti, troppe_richieste, ...
    // Errors cost no credits.
    echo $e->error, ' (HTTP ', $e->httpStatus, ')', PHP_EOL;
}
```

| Method | Endpoint | Credits |
|:---|:---|:---|
| `insurance($plate)` | `/v1/assicurazione/{plate}` | 1 |
| `inspections($plate, $type, $interval)` | `/v1/revisione/{plate}` | 2 |
| `vehicle($plate)` | `/v1/veicolo/{plate}` | 1 |
| `roadTax($plate, $region = 'auto')` | `/v1/bollo/{plate}` | 1 |
| `full($plate, $region = null)` | `/v1/completo/{plate}` | up to 3 |
| `vin($vin)` | `/v1/veicolo-vin/{vin}` | 1 |
| `account()` | `/v1/account` | free |

Credits are charged only for answers with data. Answers keep the API's Italian field names (`successo`, `dati`, `addebito`); the [API documentation](https://api.evita-multe.it/portal/docs?lang=en) explains each one in English.

`$type` is `auto`, `moto` or `rimorchio`, needed only when the API answers `targa_ambigua` (a plate in the `AA00000` format that belongs to both a motorcycle and an old trailer).

Inspection history, road tax and the full check can take up to about 60 seconds. The client waits up to 95 seconds; pass a different timeout as the third constructor argument.

## Tests

```bash
php tests/run.php
```

## Other ways in

- [OpenAPI specification](https://api.evita-multe.it/openapi.json?lang=en)
- [MCP server](https://api.evita-multe.it/mcp) for Claude, Cursor and other AI clients
- [n8n node](https://github.com/gondas33/n8n-nodes-evita-multe)

Evita Multe is a private service, not affiliated with the Italian Ministry of Transport or any public body.

## License

MIT

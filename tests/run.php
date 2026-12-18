<?php
// php tests/run.php : client checks against a local stub of the API.

declare(strict_types=1);

spl_autoload_register(function (string $c): void {
    $p = __DIR__ . '/../src/' . substr($c, strlen('EvitaMulte\\')) . '.php';
    if (is_file($p)) require $p;
});

use EvitaMulte\{Client, ApiException};

$fails = 0;
function check(string $name, bool $ok): void { global $fails; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$ok) $fails++; }

check('plate normalized', Client::plate(' ab-123 cd ') === 'AB123CD');
try { Client::plate('A'); check('short plate refused', false); } catch (ApiException $e) { check('short plate refused', $e->error === 'targa_non_valida'); }
try { new Client('nope'); check('bad key format refused', false); } catch (\InvalidArgumentException) { check('bad key format refused', true); }

$port = 8000 + random_int(100, 900);
$proc = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/stub.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
usleep(400000);
$c = new Client('em_test_abc123', "http://127.0.0.1:$port/v1");

$r = $c->insurance('ab 123 cd');
check('insurance path', $r['path'] === '/v1/assicurazione/AB123CD' && $r['dati']['stato'] === 'ATTIVA');
check('balance read from addebito', $c->balance() === 16);
check('sandbox header read', $c->isSandbox());
check('inspections with interval', $c->inspections('AB123CD', null, 24)['query'] === ['cadenza' => '24']);
check('road tax defaults to auto', $c->roadTax('AB123CD')['query'] === ['regione' => 'auto']);
check('full check without region sends no query', $c->full('AB123CD')['query'] === []);
check('vin path', $c->vin('zfa31200000123456')['path'] === '/v1/veicolo-vin/ZFA31200000123456');
check('vehicle with tipo', $c->vehicle('AB12345', 'moto')['query'] === ['tipo' => 'moto']);

foreach (['XX000XX' => 'targa_non_trovata', 'AB12345' => 'targa_ambigua'] as $p => $want) {
    try { $c->insurance($p); check("$want raised", false); }
    catch (ApiException $e) { check("$want raised", $e->error === $want && $c->balance() === 17); }
}
try { $c->insurance('RL000RL'); check('rate limit raised', false); }
catch (ApiException $e) { check('rate limit raised with Retry-After', $e->error === 'troppe_richieste' && $e->retryAfter === 7); }
try { (new Client('em_test_wrong', "http://127.0.0.1:$port/v1"))->account(); check('invalid key raised', false); }
catch (ApiException $e) { check('invalid key raised', $e->error === 'chiave_non_valida' && $e->httpStatus === 401); }

proc_terminate($proc);
echo $fails ? "$fails failed\n" : "all passed\n";
exit($fails ? 1 : 0);

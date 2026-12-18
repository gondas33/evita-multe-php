<?php
// Local stand-in for api.evita-multe.it, used by tests/run.php.
header('Content-Type: application/json');
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$err = function (int $s, string $c) { http_response_code($s); echo json_encode(['successo' => false, 'errore' => ['codice' => $c, 'messaggio' => $c], 'addebito' => ['crediti_usati' => 0, 'saldo' => 17]]); };
if ($auth !== 'Bearer em_test_abc123') { $err(401, 'chiave_non_valida'); return; }
header('X-Evita-Sandbox: 1');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$plate = basename($path);
if ($plate === 'XX000XX') { $err(404, 'targa_non_trovata'); return; }
if ($plate === 'AB12345' && ($_GET['tipo'] ?? '') === '') { $err(409, 'targa_ambigua'); return; }
if ($plate === 'RL000RL') { header('Retry-After: 7'); $err(429, 'troppe_richieste'); return; }
echo json_encode(['successo' => true, 'targa' => $plate, 'path' => $path, 'query' => $_GET, 'dati' => ['stato' => 'ATTIVA'], 'addebito' => ['crediti_usati' => 1, 'saldo' => 16]]);

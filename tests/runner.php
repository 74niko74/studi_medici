<?php
/**
 * runner.php — esegue UNA richiesta API in-process.
 * Uso: php runner.php '{"endpoint":"api/pazienti.php","method":"POST","get":{"action":"list"},"post":{},"user":{"id":1,"ruolo":"medico",...}}'
 * Stampa la risposta JSON dell'endpoint.
 */
$spec = json_decode($argv[1] ?? '{}', true) ?: exit(1);
chdir(__DIR__ . '/..');

$_SERVER['REQUEST_METHOD'] = $spec['method'] ?? 'GET';
$_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
$_GET = $spec['get'] ?? [];
$_POST = $spec['post'] ?? [];
$_FILES = $spec['files'] ?? [];

session_start();
if (!empty($spec['csrf'])) {
    $_SESSION['csrf_token'] = (string)$spec['csrf'];
    $_SERVER['HTTP_X_CSRF_TOKEN'] = (string)$spec['csrf'];
}
if (!empty($spec['user'])) {
    $_SESSION['uid'] = (int)$spec['user']['id'];
    $_SESSION['utente'] = $spec['user'];
} else {
    $_SESSION = [];
}

require __DIR__ . '/../' . $spec['endpoint'];

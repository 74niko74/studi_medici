<?php
/** Sincronizzazione automatica Prontuario con i dati ufficiali AIFA */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/aifa_sync.php';

$u = require_login();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

if ($method === 'GET') {
    $row = $pdo->query('SELECT * FROM sincronizzazioni_prontuario WHERE id=1')->fetch();
    if (!$row) {
        $row = ['ultima_sync' => null, 'stato' => 'mai', 'righe_atc' => 0, 'righe_farmaci' => 0, 'collegamenti_atc' => 0, 'messaggio' => ''];
    }
    ok(['sync' => $row]);
}

if ($method === 'POST' && $action === 'sync') {
    if ($u['ruolo'] !== 'medico') fail('Sincronizzazione riservata ai medici', 403);
    try {
        $risultato = sincronizza_prontuario_aifa($pdo);
        ok(['sync' => $risultato]);
    } catch (Throwable $e) {
        fail($e->getMessage(), 502);
    }
}

fail('Azione non valida', 404);

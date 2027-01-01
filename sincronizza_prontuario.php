<?php
/**
 * Sincronizza il Prontuario con i dati ufficiali AIFA.
 * Uso: php sincronizza_prontuario.php
 */
chdir(__DIR__);
require_once __DIR__ . '/lib/util.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/aifa_sync.php';

try {
    $result = sincronizza_prontuario_aifa(db());
    echo json_encode(['ok' => true, 'sync' => $result], JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}

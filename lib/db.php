<?php
require_once __DIR__ . '/../config.php';
if (!isset($GLOBALS['config'])) {
    $GLOBALS['config'] = $config ?? require __DIR__ . '/../config.php';
}

/** Connessione PDO a MySQL (XAMPP / MariaDB).
 *  Se il server DB non è raggiungibile (tipicamente: MySQL fermo nel pannello XAMPP),
 *  il messaggio deve essere comprensibile invece di un errore tecnico/500. */
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $c = $GLOBALS['config']['db'];
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $c['host'], $c['port'], $c['name'], $c['charset']);
        try {
            $pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'SQLSTATE[HY000] [2002]') === 0
                || strpos($e->getMessage(), 'Connection refused') !== false
                || strpos($e->getMessage(), '2002') !== false) {
                fail(sprintf(
                    'MySQL non è attivo su %s:%d. Apri il pannello XAMPP e premi Start su MySQL, poi riprova.',
                    $c['host'], $c['port']), 503);
            }
            throw $e;
        }
    }
    return $pdo;
}

<?php
/** Elenco specialità e medici (per menu a tendina) */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

require_login();
$action = $_GET['action'] ?? 'specialita';

if ($action === 'specialita') {
    ok(['specialita' => db()->query('SELECT id, nome FROM specialita ORDER BY nome')->fetchAll()]);
}

if ($action === 'medici') {
    // LEFT JOIN: un medico senza specialità assegnata NON deve sparire dai menu
    $rows = db()->query(
        'SELECT u.id, u.username, u.nome_completo, u.specialita_id, u.attivo, s.nome AS specialita
         FROM utenti u LEFT JOIN specialita s ON s.id = u.specialita_id
         WHERE u.ruolo = "medico" AND u.attivo = 1 ORDER BY s.nome, u.nome_completo')->fetchAll();
    ok(['medici' => $rows]);
}

fail('Azione non valida', 404);

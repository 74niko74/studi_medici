<?php
/** Indisponibilità eccezionali del medico + appuntamenti da riprogrammare */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$u = require_login();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

function unav_row(PDO $pdo, int $id) {
    $st = $pdo->prepare(
        'SELECT i.*, u.nome_completo AS medico, u.specialita_id,
                (SELECT COUNT(*) FROM appuntamenti a WHERE a.medico_id = i.medico_id
                  AND a.data BETWEEN i.data_inizio AND i.data_fine
                  AND a.stato NOT IN ("annullato","spostato","completato")) AS n_da_riprogrammare
         FROM indisponibilita i JOIN utenti u ON u.id = i.medico_id WHERE i.id = ?');
    $st->execute([$id]);
    return $st->fetch();
}

/** Verifica che il richiedente possa gestire l'indisponibilità del medico */
function unav_perm(array $u, int $medico_id): bool {
    return $u['ruolo'] === 'segreteria' || (int)$u['id'] === $medico_id;
}

if ($method === 'GET' && $action === 'list') {
    $rows = $pdo->query(
        'SELECT i.*, u.nome_completo AS medico, sp.nome AS specialita,
                (SELECT COUNT(*) FROM appuntamenti a WHERE a.medico_id = i.medico_id
                  AND a.data BETWEEN i.data_inizio AND i.data_fine
                  AND a.stato NOT IN ("annullato","spostato","completato")) AS n_da_riprogrammare
         FROM indisponibilita i
         JOIN utenti u ON u.id = i.medico_id
         LEFT JOIN specialita sp ON sp.id = u.specialita_id
         ORDER BY i.data_inizio DESC LIMIT 50')->fetchAll();
    ok(['indisponibilita' => $rows]);
}

if ($method === 'GET' && $action === 'toccati') {
    // appuntamenti da riprogrammare per un'indisponibilità
    $un = unav_row($pdo, (int)($_GET['id'] ?? 0));
    if (!$un) fail('Indisponibilità non trovata', 404);
    if (!unav_perm($u, (int)$un['medico_id'])) fail('Non autorizzato', 403);
    $st = $pdo->prepare(
        'SELECT a.*, p.nome AS paz_nome, p.cognome AS paz_cognome, p.telefono AS paz_telefono, sp.nome AS specialita
         FROM appuntamenti a
         JOIN pazienti p ON p.id = a.paziente_id
         JOIN utenti m ON m.id = a.medico_id
         JOIN specialita sp ON sp.id = m.specialita_id
         WHERE a.medico_id = ? AND a.data BETWEEN ? AND ?
           AND a.stato NOT IN ("annullato","spostato","completato")
         ORDER BY a.data, a.ora');
    $st->execute([$un['medico_id'], $un['data_inizio'], $un['data_fine']]);
    ok(['indisponibilita' => $un, 'toccati' => $st->fetchAll()]);
}

if ($method === 'POST') {
    $b = input_post();

    if ($action === 'create') {
        $medico_id = int_field($b, 'medico_id') ?: fail('Seleziona il medico');
        if (!unav_perm($u, $medico_id)) fail('Puoi inserire solo la tua indisponibilità', 403);
        $da = valid_date($b['data_inizio'] ?? null) ?: fail('Data inizio non valida');
        $a = valid_date($b['data_fine'] ?? null) ?: fail('Data fine non valida');
        if ($a < $da) fail('La data fine precede la data inizio');
        $motivo = str_field($b, 'motivo');
        $st = $pdo->prepare('INSERT INTO indisponibilita (medico_id, data_inizio, data_fine, motivo, created_by) VALUES (?,?,?,?,?)');
        $st->execute([$medico_id, $da, $a, $motivo, $u['id']]);
        $id = (int)$pdo->lastInsertId();
        $un = unav_row($pdo, $id);
        audit_log('create', 'indisponibilita', $id, ['medico_id' => $medico_id, 'data_inizio' => $da, 'data_fine' => $a]);
        ok(['id' => $id, 'indisponibilita' => $un]);
    }

    if ($action === 'delete') {
        $id = (int)($b['id'] ?? 0);
        $un = unav_row($pdo, $id);
        if (!$un) fail('Indisponibilità non trovata', 404);
        if (!unav_perm($u, (int)$un['medico_id'])) fail('Non autorizzato', 403);
        $pdo->prepare('DELETE FROM indisponibilita WHERE id = ?')->execute([$id]);
        audit_log('delete', 'indisponibilita', $id, ['medico_id' => (int)$un['medico_id']]);
        ok();
    }
}

fail('Azione non valida', 404);

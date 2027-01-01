<?php
/** Moduli prescrizione preformati personali del medico */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$u = require_login();
if ($u['ruolo'] !== 'medico') fail('I moduli preformati sono riservati ai medici', 403);

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

if ($method === 'GET' && $action === 'list') {
    $rows = $pdo->prepare(
        'SELECT m.id, m.nome, m.luogo, m.diagnosi, m.esami,
                (SELECT COUNT(*) FROM moduli_farmaci f WHERE f.modulo_id = m.id) AS n_farmaci
         FROM moduli m WHERE m.medico_id = ? ORDER BY m.nome');
    $rows->execute([$u['id']]);
    ok(['moduli' => $rows->fetchAll()]);
}

if ($method === 'GET' && $action === 'get') {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM moduli WHERE id = ? AND medico_id = ?');
    $st->execute([$id, $u['id']]);
    $m = $st->fetch();
    if (!$m) fail('Modulo non trovato', 404);
    $f = $pdo->prepare('SELECT prodotto, dosaggio, quantita, istruzioni FROM moduli_farmaci WHERE modulo_id = ? ORDER BY id');
    $f->execute([$id]);
    $m['farmaci'] = $f->fetchAll();
    ok(['modulo' => $m]);
}

if ($method === 'POST' && ($action === 'create' || $action === 'update')) {
    $b = input_post();
    $nome = str_field($b, 'nome');
    $luogo = str_field($b, 'luogo');
    $diagnosi = str_field($b, 'diagnosi');
    $esami = str_field($b, 'esami');
    $farmaci = valida_farmaci_prontuario($pdo, is_array($b['farmaci'] ?? null) ? $b['farmaci'] : []);
    if ($nome === '') fail('Dai un nome al modulo (es. «Visita cefalea»)');

    if ($action === 'create') {
        $st = $pdo->prepare('INSERT INTO moduli (medico_id, nome, luogo, diagnosi, esami) VALUES (?,?,?,?,?)');
        $st->execute([$u['id'], $nome, $luogo, $diagnosi, $esami]);
        $mid = (int)$pdo->lastInsertId();
    } else {
        $mid = (int)($b['id'] ?? 0);
        $st = $pdo->prepare('SELECT id FROM moduli WHERE id = ? AND medico_id = ?');
        $st->execute([$mid, $u['id']]);
        if (!$st->fetch()) fail('Modulo non trovato', 404);
        $pdo->prepare('UPDATE moduli SET nome=?, luogo=?, diagnosi=?, esami=? WHERE id=?')
            ->execute([$nome, $luogo, $diagnosi, $esami, $mid]);
        $pdo->prepare('DELETE FROM moduli_farmaci WHERE modulo_id = ?')->execute([$mid]);
    }
    $st = $pdo->prepare('INSERT INTO moduli_farmaci (modulo_id, prodotto, dosaggio, quantita, istruzioni) VALUES (?,?,?,?,?)');
    foreach ($farmaci as $f) {
        $prod = trim((string)($f['prodotto'] ?? ''));
        if ($prod === '') continue;
        $st->execute([$mid, $prod, trim((string)($f['dosaggio'] ?? '')), trim((string)($f['quantita'] ?? '')), trim((string)($f['istruzioni'] ?? ''))]);
    }
    audit_log($action, 'modulo', $mid);
    ok(['id' => $mid]);
}

if ($method === 'POST' && $action === 'delete') {
    $id = (int)(input_post()['id'] ?? 0);
    $st = $pdo->prepare('DELETE FROM moduli WHERE id = ? AND medico_id = ?');
    $st->execute([$id, $u['id']]);
    audit_log('delete', 'modulo', $id);
    ok();
}

fail('Azione non valida', 404);

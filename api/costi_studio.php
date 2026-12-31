<?php
/** Costi vivi dello studio (utenze, affitto, pulizia, personale, altro) */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$u = require_superadmin();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

if ($method === 'GET' && $action === 'list') {
    $da = valid_date($_GET['da'] ?? null);
    $a = valid_date($_GET['a'] ?? null);
    $sql = 'SELECT c.*, us.nome_completo AS inserito_da
            FROM costi_studio c LEFT JOIN utenti us ON us.id=c.created_by
            WHERE 1=1';
    $params = [];
    if ($da) { $sql .= ' AND c.data_fine >= ?'; $params[] = $da; }
    if ($a) { $sql .= ' AND c.data_inizio <= ?'; $params[] = $a; }
    $sql .= ' ORDER BY c.data_inizio DESC, c.categoria';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    ok(['costi' => $st->fetchAll()]);
}

if ($method === 'POST' && ($action === 'create' || $action === 'update')) {
    $b = input_post();
    $categorie = ['Affitto', 'Luce', 'Gas', 'Acqua', 'Internet', 'Pulizia', 'Personale', 'Assicurazione', 'Attrezzature', 'Altro'];
    $categoria = str_field($b, 'categoria');
    $importo = round((float)($b['importo'] ?? 0), 2);
    $da = valid_date($b['data_inizio'] ?? null);
    $a = valid_date($b['data_fine'] ?? null);
    $note = str_field($b, 'note');

    if (!in_array($categoria, $categorie, true)) fail('Categoria costo non valida');
    if ($importo <= 0) fail('Importo costo non valido');
    if (!$da || !$a) fail('Periodo costo non valido');
    if ($a < $da) fail('La data fine precede la data inizio');

    $id = (int)($b['id'] ?? 0);
    if ($action === 'create') {
        $st = $pdo->prepare('INSERT INTO costi_studio (categoria,importo,data_inizio,data_fine,note,created_by,updated_at) VALUES (?,?,?,?,?,?,NOW())');
        $st->execute([$categoria, $importo, $da, $a, $note, $u['id']]);
        $newId = (int)$pdo->lastInsertId();
        audit_log('create', 'costo_studio', $newId, ['categoria' => $categoria, 'importo' => $importo]);
        ok(['id' => $newId]);
    }
    if (!$id) fail('Costo non valido');
    $st = $pdo->prepare('UPDATE costi_studio SET categoria=?, importo=?, data_inizio=?, data_fine=?, note=?, updated_at=NOW() WHERE id=?');
    $st->execute([$categoria, $importo, $da, $a, $note, $id]);
    audit_log('update', 'costo_studio', $id, ['categoria' => $categoria, 'importo' => $importo]);
    ok(['id' => $id]);
}

if ($method === 'POST' && $action === 'delete') {
    $id = (int)(input_post()['id'] ?? 0);
    $st = $pdo->prepare('SELECT categoria, importo FROM costi_studio WHERE id=?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) fail('Costo non trovato', 404);
    $pdo->prepare('DELETE FROM costi_studio WHERE id=?')->execute([$id]);
    audit_log('delete', 'costo_studio', $id, ['categoria' => $row['categoria'], 'importo' => $row['importo']]);
    ok();
}

fail('Azione non valida', 404);

<?php
/** Gestione degli accordi commerciali con i medici (solo superamministratore) */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$u = require_login();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

if ($method === 'GET' && $action === 'list') {
    require_superadmin();
    $medicoId = (int)($_GET['medico_id'] ?? 0);
    $sql = 'SELECT a.*, u.nome_completo AS medico, s.nome AS specialita,
                   u.attivo AS medico_attivo
            FROM accordi_medici a
            JOIN utenti u ON u.id = a.medico_id
            LEFT JOIN specialita s ON s.id = u.specialita_id
            WHERE 1=1';
    $params = [];
    if ($medicoId) {
        $sql .= ' AND a.medico_id = ?';
        $params[] = $medicoId;
    }
    $sql .= ' ORDER BY a.attivo DESC, a.data_inizio DESC, u.nome_completo';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    ok(['accordi' => $st->fetchAll()]);
}

if ($method === 'GET' && $action === 'medici') {
    require_superadmin();
    $rows = $pdo->query(
        'SELECT u.id, u.nome_completo, u.specialita_id, s.nome AS specialita,
                (SELECT COUNT(*) FROM accordi_medici a
                 WHERE a.medico_id = u.id AND a.attivo = 1
                   AND a.data_inizio <= CURDATE()
                   AND (a.data_fine IS NULL OR a.data_fine >= CURDATE())) AS accordi_attivi
         FROM utenti u LEFT JOIN specialita s ON s.id = u.specialita_id
         WHERE u.ruolo = "medico" AND u.attivo = 1
         ORDER BY s.nome, u.nome_completo'
    )->fetchAll();
    ok(['medici' => $rows]);
}

if ($method === 'POST' && ($action === 'create' || $action === 'update')) {
    $u = require_superadmin();
    $b = input_post();
    $medicoId = int_field($b, 'medico_id') ?: 0;
    $tipo = in_array($b['tipo'] ?? '', ['percentuale', 'fisso', 'misto'], true)
        ? $b['tipo'] : 'percentuale';
    $percentuale = round((float)($b['percentuale'] ?? 0), 2);
    $importoFisso = round((float)($b['importo_fisso'] ?? 0), 2);
    $dataInizio = valid_date($b['data_inizio'] ?? null);
    $dataFine = valid_date($b['data_fine'] ?? null);
    $note = str_field($b, 'note');
    $attivo = !empty($b['attivo']) ? 1 : 0;

    if (!$medicoId) fail('Seleziona il medico');
    $st = $pdo->prepare('SELECT COUNT(*) c FROM utenti WHERE id=? AND ruolo="medico" AND attivo=1');
    $st->execute([$medicoId]);
    if (!(int)$st->fetch()['c']) fail('Medico non valido o disattivato');
    if (!$dataInizio) fail('Data inizio non valida');
    if ($dataFine && $dataFine < $dataInizio) fail('La data fine precede la data inizio');
    if ($percentuale < 0 || $percentuale > 100) fail('Percentuale non valida (0-100%)');
    if ($importoFisso < 0) fail('Importo fisso non valido');

    if ($tipo === 'percentuale') $importoFisso = 0;
    if ($tipo === 'fisso') $percentuale = 0;
    if ($tipo === 'misto' && $percentuale <= 0 && $importoFisso <= 0) {
        fail('Indica percentuale o importo fisso per l’accordo misto');
    }

    $id = (int)($b['id'] ?? 0);
    if ($action === 'update' && !$id) fail('Accordo non valido');

    if ($attivo) {
        $sql = 'SELECT COUNT(*) c FROM accordi_medici
                WHERE medico_id = ? AND attivo = 1 AND id <> ?
                  AND data_inizio <= COALESCE(?, "9999-12-31")
                  AND COALESCE(data_fine, "9999-12-31") >= ?';
        $st = $pdo->prepare($sql);
        $st->execute([$medicoId, $id, $dataFine, $dataInizio]);
        if ((int)$st->fetch()['c']) fail('Esiste già un accordo attivo sovrapposto per questo medico');
    }

    if ($action === 'create') {
        $st = $pdo->prepare(
            'INSERT INTO accordi_medici
             (medico_id,tipo,percentuale,importo_fisso,data_inizio,data_fine,note,attivo,created_by,updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,NOW())');
        $st->execute([$medicoId, $tipo, $percentuale, $importoFisso, $dataInizio, $dataFine, $note, $attivo, $u['id']]);
        $newId = (int)$pdo->lastInsertId();
        audit_log('create', 'accordo_medico', $newId, ['medico_id' => $medicoId, 'tipo' => $tipo]);
        ok(['id' => $newId]);
    }

    $st = $pdo->prepare(
        'UPDATE accordi_medici SET medico_id=?, tipo=?, percentuale=?, importo_fisso=?,
         data_inizio=?, data_fine=?, note=?, attivo=?, updated_at=NOW() WHERE id=?');
    $st->execute([$medicoId, $tipo, $percentuale, $importoFisso, $dataInizio, $dataFine, $note, $attivo, $id]);
    audit_log('update', 'accordo_medico', $id, ['medico_id' => $medicoId, 'tipo' => $tipo]);
    ok(['id' => $id]);
}

if ($method === 'POST' && $action === 'delete') {
    $u = require_superadmin();
    $id = (int)(input_post()['id'] ?? 0);
    $st = $pdo->prepare('SELECT medico_id, tipo FROM accordi_medici WHERE id=?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) fail('Accordo non trovato', 404);
    $pdo->prepare('DELETE FROM accordi_medici WHERE id=?')->execute([$id]);
    audit_log('delete', 'accordo_medico', $id, ['medico_id' => (int)$row['medico_id'], 'tipo' => $row['tipo']]);
    ok();
}

fail('Azione non valida', 404);

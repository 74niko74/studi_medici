<?php
/** Gestione dello studio: anagrafica medici e fasce orarie delle stanze (solo segreteria in scrittura) */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

require_login();

function GIORNI_LABEL(int $n): string {
    return ['', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato', 'domenica'][$n] ?? '';
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

/* ---------- LETTURE (utente qualsiasi) ---------- */
if ($method === 'GET' && $action === 'fasce') {
    $rows = $pdo->query(
        'SELECT f.*, s.nome AS specialita, u.nome_completo AS medico
         FROM stanze_fasce f
         LEFT JOIN specialita s ON s.id = f.specialita_id
         LEFT JOIN utenti u ON u.id = f.medico_id
         ORDER BY f.stanza, f.giorno_settimana, f.ora_inizio')->fetchAll();
    ok(['fasce' => $rows]);
}

if ($method === 'GET' && $action === 'medici') {
    $rows = $pdo->query(
        'SELECT u.id, u.username, u.nome_completo, u.specialita_id, s.nome AS specialita, u.attivo,
                u.telefono, u.email,
                (SELECT COUNT(*) FROM appuntamenti a WHERE a.medico_id = u.id AND a.stato NOT IN ("annullato","spostato")) AS n_appuntamenti,
                (SELECT COUNT(*) FROM appuntamenti a2 WHERE a2.medico_id = u.id AND a2.importo > a2.pagato AND a2.stato NOT IN ("annullato","spostato")) AS n_insoluti
         FROM utenti u LEFT JOIN specialita s ON s.id = u.specialita_id
         WHERE u.ruolo = "medico" ORDER BY u.attivo DESC, s.nome, u.nome_completo')->fetchAll();
    ok(['medici' => $rows]);
}

/* ---------- SCRITTURE (solo segreteria) ---------- */
require_segreteria();

if ($method === 'POST' && $action === 'medico_create') {
    $b = input_post();
    $username = str_field($b, 'username');
    $nome = str_field($b, 'nome_completo');
    $password = (string)($b['password'] ?? '');
    $specialita_id = int_field($b, 'specialita_id');
    if ($username === '' || !preg_match('/^[a-z0-9._-]{3,50}$/i', $username)) fail('Username non valido (3-50 caratteri, lettere/numeri/punti)');
    if ($nome === '') fail('Nome completo obbligatorio');
    if (strlen($password) < 6) fail('Password di almeno 6 caratteri');
    if (!$specialita_id) fail('Specialità obbligatoria');
    $st = $pdo->prepare('SELECT COUNT(*) c FROM utenti WHERE username = ?');
    $st->execute([$username]);
    if ($st->fetch()['c']) fail('Username già esistente');
    $st = $pdo->prepare('SELECT COUNT(*) c FROM specialita WHERE id = ?');
    $st->execute([$specialita_id]);
    if (!$st->fetch()['c']) fail('Specialità non valida');
    $telefono = str_field($b, 'telefono');
    $email = str_field($b, 'email');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Email non valida');
    $st = $pdo->prepare('INSERT INTO utenti (username, password_hash, ruolo, nome_completo, specialita_id, telefono, email) VALUES (?,?,"medico",?,?,?,?)');
    $st->execute([$username, password_hash($password, PASSWORD_DEFAULT), $nome, $specialita_id, $telefono, $email]);
    $newId = (int)$pdo->lastInsertId();
    audit_log('create', 'medico', $newId, ['username' => $username, 'specialita_id' => $specialita_id]);
    ok(['id' => $newId]);
}

if ($method === 'POST' && $action === 'medico_update') {
    $b = input_post();
    $id = (int)($b['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM utenti WHERE id = ? AND ruolo = "medico"');
    $st->execute([$id]);
    $m = $st->fetch();
    if (!$m) fail('Medico non trovato', 404);
    $nome = str_field($b, 'nome_completo') ?: $m['nome_completo'];
    $specialita_id = int_field($b, 'specialita_id') ?: (int)$m['specialita_id'];
    $attivo = !empty($b['attivo']) ? 1 : (isset($b['attivo']) ? 0 : (int)$m['attivo']);
    $password = (string)($b['password'] ?? '');
    if ($password !== '' && strlen($password) < 6) fail('Password di almeno 6 caratteri');
    $telefono = str_field($b, 'telefono') !== '' ? str_field($b, 'telefono') : $m['telefono'];
    $email = str_field($b, 'email') !== '' ? str_field($b, 'email') : $m['email'];
    if (isset($b['telefono'])) $telefono = str_field($b, 'telefono');
    if (isset($b['email'])) {
        $email = str_field($b, 'email');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Email non valida');
    }
    $st = $pdo->prepare('UPDATE utenti SET nome_completo=?, specialita_id=?, attivo=?, telefono=?, email=? WHERE id=?');
    $st->execute([$nome, $specialita_id, $attivo, $telefono, $email, $id]);
    if ($password !== '') {
        $pdo->prepare('UPDATE utenti SET password_hash=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    }
    audit_log('update', 'medico', $id, ['attivo' => $attivo, 'specialita_id' => $specialita_id]);
    ok();
}

/** Validazione condivisa create/update fascia: ritorna i valori normalizzati
 *  o interrompe con fail(). $excludeId è l'id della fascia in modifica (0 in creazione). */
function valida_fascia(PDO $pdo, array $b, int $excludeId = 0): array {
    $stanza = int_field($b, 'stanza');
    $giorno = int_field($b, 'giorno_settimana');
    $ini = valid_time($b['ora_inizio'] ?? null) ?: fail('Ora inizio non valida');
    $fine = valid_time($b['ora_fine'] ?? null) ?: fail('Ora fine non valida');
    $specialita_id = int_field($b, 'specialita_id');
    $medico_id = int_field($b, 'medico_id');
    if ($stanza < 1 || $stanza > 3) fail('Stanza non valida');
    if ($giorno < 1 || $giorno > 7) fail('Giorno non valido');
    if ($ini === $fine || strcmp($ini, $fine) >= 0) fail('L\'ora di fine deve essere successiva all\'ora di inizio');
    if ($specialita_id) {
        $st = $pdo->prepare('SELECT COUNT(*) c FROM specialita WHERE id=?'); $st->execute([$specialita_id]);
        if (!$st->fetch()['c']) fail('Specialità non valida');
    }
    if ($medico_id) {
        $st = $pdo->prepare('SELECT COUNT(*) c FROM utenti WHERE id=? AND ruolo="medico"'); $st->execute([$medico_id]);
        if (!$st->fetch()['c']) fail('Medico non valido');
    }
    // Logica di controllo: su una stanza, in un dato giorno, ogni fascia oraria
    // appartiene a UN SOLO specialista (specialità + eventuale medico vincolato).
    // Fasce sovrapposte con specialità diversa, medico diverso o vincoli diversi → bloccate.
    // In modifica la fascia stessa è esclusa dal controllo di sovrapposizione.
    $st = $pdo->prepare(
        'SELECT f.id, f.ora_inizio, f.ora_fine, f.specialita_id, f.medico_id,
                s.nome AS specialita, u.nome_completo AS medico
         FROM stanze_fasce f
         LEFT JOIN specialita s ON s.id = f.specialita_id
         LEFT JOIN utenti u ON u.id = f.medico_id
         WHERE f.stanza = ? AND f.giorno_settimana = ?
           AND f.id <> ?
           AND f.ora_inizio < ? AND f.ora_fine > ?');
    $st->execute([$stanza, $giorno, $excludeId, $fine, $ini]);
    return [$stanza, $giorno, $ini, $fine, $specialita_id, $medico_id, $st->fetchAll()];
}

if ($method === 'POST' && $action === 'fascia_create') {
    $b = input_post();
    [$stanza, $giorno, $ini, $fine, $specialita_id, $medico_id, $sovrapposte] = valida_fascia($pdo, $b);
    foreach ($sovrapposte as $f) {
        $stessoPossesso = ((int)$f['specialita_id'] === (int)($specialita_id ?? 0))
                       && ((int)($f['medico_id'] ?? 0) === (int)($medico_id ?? 0));
        if ($stessoPossesso) {
            if (substr($f['ora_inizio'], 0, 5) === $ini && substr($f['ora_fine'], 0, 5) === $fine) {
                fail(sprintf('Fascia già esistente: stanza %d, %s dalle %s alle %s%s.',
                    $stanza, GIORNI_LABEL($giorno), substr($f['ora_inizio'], 0, 5), substr($f['ora_fine'], 0, 5),
                    $f['medico'] ? ' (solo ' . $f['medico'] . ')' : ''), 409);
            }
            fail(sprintf('Conflitto: lo stesso specialista ha già una fascia sovrapposta (stanza %d, %s %s–%s): ' .
                'le fasce dello stesso specialista non si sovrappongono.',
                $stanza, GIORNI_LABEL($giorno), substr($f['ora_inizio'], 0, 5), substr($f['ora_fine'], 0, 5)), 409);
        }
        fail(sprintf(
            'Conflitto: la stanza %d il %s dalle %s alle %s è già assegnata a %s%s. ' .
            'Le fasce sovrapposte devono appartenere allo stesso specialista: ' .
            'modifica gli orari o elimina la fascia esistente prima di inserirne una nuova.',
            $stanza, GIORNI_LABEL($giorno), substr($f['ora_inizio'], 0, 5), substr($f['ora_fine'], 0, 5),
            $f['specialita'] ?: 'qualsiasi specialità',
            $f['medico'] ? ' (solo ' . $f['medico'] . ')' : ''), 409);
    }
    $st = $pdo->prepare('INSERT INTO stanze_fasce (stanza, giorno_settimana, ora_inizio, ora_fine, specialita_id, medico_id) VALUES (?,?,?,?,?,?)');
    $st->execute([$stanza, $giorno, $ini, $fine, $specialita_id, $medico_id]);
    $newId = (int)$pdo->lastInsertId();
    audit_log('create', 'fascia_oraria', $newId, ['stanza' => $stanza, 'giorno' => $giorno, 'ora_inizio' => $ini, 'ora_fine' => $fine]);
    ok(['id' => $newId]);
}

if ($method === 'POST' && $action === 'fascia_update') {
    $b = input_post();
    $id = (int)($b['id'] ?? 0);
    $st = $pdo->prepare('SELECT id FROM stanze_fasce WHERE id = ?');
    $st->execute([$id]);
    if (!$st->fetch()) fail('Fascia non trovata', 404);
    [$stanza, $giorno, $ini, $fine, $specialita_id, $medico_id, $sovrapposte] = valida_fascia($pdo, $b, $id);
    foreach ($sovrapposte as $f) {
        $stessoPossesso = ((int)$f['specialita_id'] === (int)($specialita_id ?? 0))
                       && ((int)($f['medico_id'] ?? 0) === (int)($medico_id ?? 0));
        if ($stessoPossesso) {
            if (substr($f['ora_inizio'], 0, 5) === $ini && substr($f['ora_fine'], 0, 5) === $fine) {
                fail(sprintf('Fascia già esistente: stanza %d, %s dalle %s alle %s%s.',
                    $stanza, GIORNI_LABEL($giorno), substr($f['ora_inizio'], 0, 5), substr($f['ora_fine'], 0, 5),
                    $f['medico'] ? ' (solo ' . $f['medico'] . ')' : ''), 409);
            }
            fail(sprintf('Conflitto: lo stesso specialista ha già una fascia sovrapposta (stanza %d, %s %s–%s): ' .
                'le fasce dello stesso specialista non si sovrappongono.',
                $stanza, GIORNI_LABEL($giorno), substr($f['ora_inizio'], 0, 5), substr($f['ora_fine'], 0, 5)), 409);
        }
        fail(sprintf(
            'Conflitto: la stanza %d il %s dalle %s alle %s è già assegnata a %s%s. ' .
            'Le fasce sovrapposte devono appartenere allo stesso specialista: ' .
            'modifica gli orari o elimina la fascia esistente prima di inserirne una nuova.',
            $stanza, GIORNI_LABEL($giorno), substr($f['ora_inizio'], 0, 5), substr($f['ora_fine'], 0, 5),
            $f['specialita'] ?: 'qualsiasi specialità',
            $f['medico'] ? ' (solo ' . $f['medico'] . ')' : ''), 409);
    }
    $st = $pdo->prepare('UPDATE stanze_fasce SET stanza=?, giorno_settimana=?, ora_inizio=?, ora_fine=?, specialita_id=?, medico_id=? WHERE id=?');
    $st->execute([$stanza, $giorno, $ini, $fine, $specialita_id, $medico_id, $id]);
    audit_log('update', 'fascia_oraria', $id, ['stanza' => $stanza, 'giorno' => $giorno, 'ora_inizio' => $ini, 'ora_fine' => $fine, 'medico_id' => $medico_id]);
    ok(['id' => $id]);
}

if ($method === 'POST' && $action === 'fascia_delete') {
    $id = (int)(input_post()['id'] ?? 0);
    $st = $pdo->prepare('DELETE FROM stanze_fasce WHERE id = ?');
    $st->execute([$id]);
    audit_log('delete', 'fascia_oraria', $id);
    ok();
}

fail('Azione non valida', 404);

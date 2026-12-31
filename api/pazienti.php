<?php
/** Gestione schede paziente */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$u = require_login();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

if ($method === 'GET' && $action === 'list') {
    $q = trim($_GET['q'] ?? '');
    $spec = filtro_specialita($u);
    $sel = $_GET['specialita_id'] ?? '';
    if ($spec !== null) $sel = $spec;

    $sql = 'SELECT p.*, s.nome AS specialita, mm.nome_completo AS medico_riferimento, ua.nome_completo AS affido_medico
            FROM pazienti p
            JOIN specialita s ON s.id = p.specialita_id
            LEFT JOIN utenti mm ON mm.id = p.medico_id
            LEFT JOIN utenti ua ON ua.id = p.affido_medico_id
            WHERE 1=1';
    $par = [];
    if ($sel !== '' && $sel !== null) { $sql .= ' AND p.specialita_id = ?'; $par[] = (int)$sel; }
    if ($u['ruolo'] === 'medico') {
        /* il medico vede SOLO i pazienti a suo carico più quelli in affido temporaneo a lui */
        $sql .= ' AND (p.medico_id = ? OR (p.affido_medico_id = ? AND (p.affido_fine IS NULL OR p.affido_fine >= CURDATE())))';
        $par[] = (int)$u['id'];
        $par[] = (int)$u['id'];
    }
    if ($q !== '') {
        $termini = preg_split('/\s+/u', trim($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$termini) $termini = [$q];
        foreach ($termini as $termine) {
            $sql .= ' AND (CONCAT_WS(" ", p.nome, p.cognome, p.telefono) LIKE ?
                           OR CONCAT_WS(" ", p.cognome, p.nome, p.telefono) LIKE ?
                           OR p.data_nascita LIKE ?)';
            $like = '%' . $termine . '%';
            $par[] = $like;
            $par[] = $like;
            $par[] = $like;
        }
    }
    $sql .= ' ORDER BY p.cognome, p.nome LIMIT 500';
    $st = $pdo->prepare($sql);
    try {
        $st->execute($par);
    } catch (PDOException $e) {
        /* Database non ancora migrato (mancano data_nascita / medico_id / affido_*):
         * degrada con la query storica invece di rompere la lista, così l'app resta
         * utilizzabile anche prima di avviare l'installer. */
        if (strpos($e->getMessage(), '42S22') === false && strpos($e->getMessage(), 'Unknown column') === false) throw $e;
        $sql0 = 'SELECT p.*, s.nome AS specialita
                 FROM pazienti p JOIN specialita s ON s.id = p.specialita_id WHERE 1=1';
        $par0 = [];
        if ($sel !== '' && $sel !== null) { $sql0 .= ' AND p.specialita_id = ?'; $par0[] = (int)$sel; }
        if ($q !== '') {
            foreach (preg_split('/\s+/u', trim($q), -1, PREG_SPLIT_NO_EMPTY) ?: [$q] as $termine) {
                $like = '%' . $termine . '%';
                $sql0 .= ' AND (CONCAT_WS(" ", p.nome, p.cognome, p.telefono) LIKE ?
                               OR CONCAT_WS(" ", p.cognome, p.nome, p.telefono) LIKE ?)';
                $par0[] = $like;
                $par0[] = $like;
            }
        }
        $sql0 .= ' ORDER BY p.cognome, p.nome LIMIT 500';
        $st = $pdo->prepare($sql0);
        $st->execute($par0);
    }
    ok(['pazienti' => $st->fetchAll()]);
}

if ($method === 'GET' && $action === 'get') {
    $id = (int)($_GET['id'] ?? 0);
    $p = assert_paziente_access($u, $id);

    $st = $pdo->prepare(
        'SELECT r.*, u.nome_completo AS medico,
                (SELECT COUNT(*) FROM ricette_farmaci f WHERE f.ricetta_id = r.id) AS n_farmaci
         FROM ricette r JOIN utenti u ON u.id = r.medico_id
         WHERE r.paziente_id = ? ORDER BY r.data DESC, r.id DESC');
    $st->execute([$id]);

    $st2 = $pdo->prepare(
        'SELECT a.*, m.nome_completo AS medico, sp.nome AS specialita
         FROM appuntamenti a
         JOIN utenti m ON m.id = a.medico_id
         JOIN specialita sp ON sp.id = m.specialita_id
         WHERE a.paziente_id = ? ORDER BY a.data DESC, a.ora DESC');
    $st2->execute([$id]);

    $p['medico_riferimento'] = null;
    if ($p['medico_id'] ?? null) {
        $stM = $pdo->prepare('SELECT nome_completo FROM utenti WHERE id = ?');
        $stM->execute([$p['medico_id']]);
        $p['medico_riferimento'] = $stM->fetchColumn() ?: null;
    }
    $p['affido_medico'] = null;
    if ($p['affido_medico_id'] ?? null) {
        $stA = $pdo->prepare('SELECT nome_completo FROM utenti WHERE id = ?');
        $stA->execute([$p['affido_medico_id']]);
        $p['affido_medico'] = $stA->fetchColumn() ?: null;
    }

    ok(['paziente' => $p, 'ricette' => $st->fetchAll(), 'appuntamenti' => $st2->fetchAll()]);
}

if ($method === 'POST' && ($action === 'create' || $action === 'update')) {
    if ($u['ruolo'] === 'superadmin') fail('Il superamministratore non può modificare dati pazienti', 403);
    $b = input_post();
    $nome = str_field($b, 'nome');
    $cognome = str_field($b, 'cognome');
    $indirizzo = str_field($b, 'indirizzo');
    $telefono = str_field($b, 'telefono');
    /* data di nascita: distingue i pazienti omonimi (facoltativa, formato YYYY-MM-DD) */
    $dataNascita = valid_date(trim($b['data_nascita'] ?? '') ?? null);
    if (($b['data_nascita'] ?? '') !== '' && $dataNascita === null) fail('Data di nascita non valida (formato YYYY-MM-DD)');
    $spec = filtro_specialita($u);
    $spec_id = $spec !== null ? $spec : int_field($b, 'specialita_id');
    if ($nome === '' || $cognome === '') fail('Nome e cognome sono obbligatori');
    if ($action === 'create' && !$spec_id) fail('Specialità obbligatoria');

    /* medico di riferimento: il medico che crea il paziente lo assegna a se stesso;
     * la segreteria può scegliere (tra i medici della specialità del paziente) o rimandare */
    if ($u['ruolo'] === 'medico') {
        $medicoRif = (int)$u['id'];
    } else {
        $medicoRif = int_field($b, 'medico_riferimento') ?: null;
        if ($medicoRif) {
            $st = $pdo->prepare('SELECT COUNT(*) c FROM utenti WHERE id=? AND ruolo="medico" AND attivo=1 AND specialita_id=?');
            $st->execute([$medicoRif, $spec_id]);
            if (!$st->fetch()['c']) fail('Il medico scelto non appartiene alla specialità del paziente');
        }
    }

    /* affido temporaneo (solo segreteria): altro medico attivo, diverso dal riferimento,
     * con eventuale data di fine (non nel passato). Scopo: coprire quando non c'è un
     * medico disponibile per la specialità del paziente. */
    $affidoMedico = null;
    $affidoFine = null;
    if ($u['ruolo'] !== 'medico') {
        $affidoMedico = int_field($b, 'affido_medico') ?: null;
        $affidoFine = valid_date(trim($b['affido_fine'] ?? '') ?? null);
        if (($b['affido_fine'] ?? '') !== '' && $affidoFine === null) fail('Data di fine affido non valida');
        if ($affidoMedico) {
            $st = $pdo->prepare('SELECT COUNT(*) c FROM utenti WHERE id=? AND ruolo="medico" AND attivo=1');
            $st->execute([$affidoMedico]);
            if (!$st->fetch()['c']) fail('Medico per l\'affido non valido');
            if ((int)$medicoRif === (int)$affidoMedico) fail('L\'affido temporaneo non può coincidere con il medico di riferimento');
            if ($affidoFine && $affidoFine < date('Y-m-d')) fail('La data di fine affido non può essere nel passato');
        } else {
            $affidoFine = null;
        }
    }

    if ($action === 'create') {
        $st = $pdo->prepare(
            'INSERT INTO pazienti (specialita_id, nome, cognome, indirizzo, telefono, data_nascita, medico_id, affido_medico_id, affido_fine, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?)');
        $st->execute([$spec_id, $nome, $cognome, $indirizzo, $telefono, $dataNascita, $medicoRif, $affidoMedico, $affidoFine, $u['id']]);
        $newId = (int)$pdo->lastInsertId();
        audit_log('create', 'paziente', $newId, ['specialita_id' => $spec_id]);
        ok(['id' => $newId]);
    } else {
        $id = (int)($b['id'] ?? 0);
        $p = assert_paziente_access($u, $id);
        if ($u['ruolo'] === 'medico') {
            $spec_id = (int)$p['specialita_id'];
        } elseif (!$spec_id) {
            $spec_id = (int)$p['specialita_id']; // mantieni la specialità attuale
        }
        /* Update parziale: i campi NON presenti nel payload mantengono il valore
         * attuale (un edit di sola anagrafica non deve slegare il paziente dal
         * medico di riferimento né cancellare data di nascita e affido). */
        if (!array_key_exists('data_nascita', $b)) {
            $dataNascita = $p['data_nascita'] ?: null;
        }
        if ($u['ruolo'] !== 'medico') {
            if (!array_key_exists('medico_riferimento', $b)) {
                $medicoRif = $p['medico_id'] ? (int)$p['medico_id'] : null;
            }
            if (!array_key_exists('affido_medico', $b)) {
                $affidoMedico = $p['affido_medico_id'] ? (int)$p['affido_medico_id'] : null;
            }
            if (!array_key_exists('affido_fine', $b)) {
                $affidoFine = $p['affido_fine'] ?: null;
            }
        }
        $st = $pdo->prepare(
            'UPDATE pazienti SET specialita_id=?, nome=?, cognome=?, indirizzo=?, telefono=?, data_nascita=?, medico_id=?, affido_medico_id=?, affido_fine=? WHERE id=?');
        $st->execute([$spec_id, $nome, $cognome, $indirizzo, $telefono, $dataNascita, $medicoRif, $affidoMedico, $affidoFine, $id]);
        audit_log('update', 'paziente', $id, ['specialita_id' => $spec_id]);
        ok(['id' => $id]);
    }
}

fail('Azione non valida', 404);

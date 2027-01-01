<?php
/** Gestione ricette: elettroniche (interfaccia farmaci) e cartacee (PDF scansionato) */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$u = require_login();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

function salva_farmaci(PDO $pdo, int $ricetta_id, $farmaci): void {
    if (!is_array($farmaci)) $farmaci = [];
    $st = $pdo->prepare(
        'INSERT INTO ricette_farmaci (ricetta_id, prodotto, dosaggio, quantita, istruzioni) VALUES (?,?,?,?,?)');
    foreach ($farmaci as $f) {
        $prod = trim((string)($f['prodotto'] ?? ''));
        if ($prod === '') continue;
        $st->execute([
            $ricetta_id, $prod,
            trim((string)($f['dosaggio'] ?? '')),
            trim((string)($f['quantita'] ?? '')),
            trim((string)($f['istruzioni'] ?? '')),
        ]);
    }
}

/** Salva il PDF scansionato e ritorna [file, nome_originale] */
function salva_pdf(array $u, array $paziente): array {
    $cfg = $GLOBALS['config']['app'];
    if (empty($_FILES['pdf']) || $_FILES['pdf']['error'] === UPLOAD_ERR_NO_FILE) {
        fail('Carica il PDF scansionato della ricetta');
    }
    $f = $_FILES['pdf'];
    if ($f['error'] !== UPLOAD_ERR_OK) fail('Errore caricamento file (codice ' . $f['error'] . ')');
    if ($f['size'] > $cfg['max_pdf_mb'] * 1024 * 1024) fail('File troppo grande (max ' . $cfg['max_pdf_mb'] . ' MB)');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if ($ext !== 'pdf') fail('Sono ammessi solo file PDF');
    // Verifica header PDF
    $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 5);
    if (substr($head, 0, 5) !== '%PDF-') fail('Il file non è un PDF valido');

    $name = sprintf('ricetta_%s_%s.pdf', $paziente['id'], bin2hex(random_bytes(6)));
    $dest = uploads_dir('') . '/' . $name;
    if (!move_uploaded_file($f['tmp_name'], $dest) && !@copy($f['tmp_name'], $dest)) {
        fail('Impossibile salvare il PDF');
    }
    @chmod($dest, 0666); // il file resta modificabile/eliminabile dall'utente dello studio, non solo da Apache
    return [$name, $f['name']];
}

if ($method === 'GET' && $action === 'list') {
    $pid = (int)($_GET['paziente_id'] ?? 0);
    assert_paziente_access($u, $pid);
    $st = $pdo->prepare(
        'SELECT r.*, u.nome_completo AS medico,
                (SELECT COUNT(*) FROM ricette_farmaci f WHERE f.ricetta_id = r.id) AS n_farmaci
         FROM ricette r JOIN utenti u ON u.id = r.medico_id
         WHERE r.paziente_id = ? ORDER BY r.data DESC, r.id DESC');
    $st->execute([$pid]);
    ok(['ricette' => $st->fetchAll()]);
}

if ($method === 'GET' && $action === 'elenco') {
    // Elenco completo prescrizioni (per la sezione Contabilità), con filtri
    $tipo = in_array($_GET['tipo'] ?? '', ['elettronica', 'cartacea'], true) ? $_GET['tipo'] : '';
    $spec = filtro_specialita($u);
    $selSpec = $spec !== null ? $spec : (int)($_GET['specialita_id'] ?? 0);
    $medico = $_GET['medico_id'] ?? '';
    $da = valid_date($_GET['da'] ?? null);
    $a = valid_date($_GET['a'] ?? null);
    $q = trim($_GET['q'] ?? '');
    $sql = 'SELECT r.id, r.tipo, r.data, r.diagnosi, r.pdf_originale,
                   p.id AS paziente_id, p.nome AS paz_nome, p.cognome AS paz_cognome, s.nome AS specialita,
                   u.nome_completo AS medico,
                   (SELECT COUNT(*) FROM ricette_farmaci f WHERE f.ricetta_id = r.id) AS n_farmaci
            FROM ricette r
            JOIN pazienti p ON p.id = r.paziente_id
            JOIN utenti u ON u.id = r.medico_id
            JOIN specialita s ON s.id = p.specialita_id WHERE 1=1';
    $par = [];
    if ($tipo) { $sql .= ' AND r.tipo = ?'; $par[] = $tipo; }
    if ($selSpec) { $sql .= ' AND p.specialita_id = ?'; $par[] = $selSpec; }
    if ($medico !== '' && $medico !== null) { $sql .= ' AND r.medico_id = ?'; $par[] = (int)$medico; }
    if ($da) { $sql .= ' AND r.data >= ?'; $par[] = $da; }
    if ($a) { $sql .= ' AND r.data <= ?'; $par[] = $a; }
    if ($q !== '') { $sql .= ' AND (p.cognome LIKE ? OR p.nome LIKE ?)'; $like = "%$q%"; array_push($par, $like, $like); }
    $sql .= ' ORDER BY r.data DESC, r.id DESC LIMIT 300';
    $st = $pdo->prepare($sql); $st->execute($par);
    ok(['ricette' => $st->fetchAll()]);
}

if ($method === 'GET' && $action === 'get') {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT r.*, u.nome_completo AS medico, p.nome AS paz_nome, p.cognome AS paz_cognome,
                                s.nome AS specialita
                         FROM ricette r JOIN utenti u ON u.id=r.medico_id
                         JOIN pazienti p ON p.id = r.paziente_id
                         JOIN specialita s ON s.id = p.specialita_id
                         WHERE r.id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) fail('Ricetta non trovata', 404);
    assert_paziente_access($u, (int)$r['paziente_id']);
    $f = $pdo->prepare('SELECT prodotto, dosaggio, quantita, istruzioni FROM ricette_farmaci WHERE ricetta_id = ? ORDER BY id');
    $f->execute([$id]);
    $r['farmaci'] = $f->fetchAll();
    ok(['ricetta' => $r]);
}

if ($method === 'GET' && $action === 'pdf') {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT pdf_file, pdf_originale, paziente_id FROM ricette WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r || !$r['pdf_file']) fail('PDF non disponibile', 404);
    assert_paziente_access($u, (int)$r['paziente_id']);
    $path = $GLOBALS['config']['app']['uploads_dir'] . '/' . $r['pdf_file'];
    if (!is_file($path)) fail('File non trovato', 404);
    header('Content-Type: application/pdf');
    /* pdf_originale è il nome scelto dall'utente: senza sanificazione potrebbe
     * contenere virgolette o CR/LF e rompere l'header (pagina bianca / injection). */
    $orig = (string)($r['pdf_originale'] ?: 'ricetta.pdf');
    $ascii = preg_replace('/[^A-Za-z0-9 ._-]/', '_', $orig);
    if (!$ascii) $ascii = 'ricetta.pdf';
    header('Content-Disposition: inline; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($orig));
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

if ($method === 'POST' && $action === 'create') {
    // Ricetta ELETTRONICA: interfaccia per inserire i medicinali (solo medici)
    if ($u['ruolo'] !== 'medico') fail('Le ricette elettroniche sono riservate ai medici', 403);
    $b = input_post();
    $paziente = assert_paziente_access($u, (int)($b['paziente_id'] ?? 0));
    $diagnosi = str_field($b, 'diagnosi');
    $luogo = str_field($b, 'luogo');
    $esami = str_field($b, 'esami');
    $note = str_field($b, 'note');
    $data = valid_date($b['data'] ?? date('Y-m-d')) ?: date('Y-m-d');
    if ($diagnosi === '') fail('Indica la diagnosi');
    $farmaci = valida_farmaci_prontuario($pdo, is_array($b['farmaci'] ?? null) ? $b['farmaci'] : []);
    if (!is_array($farmaci) || !count(array_filter($farmaci, fn($f) => trim((string)($f['prodotto'] ?? '')) !== ''))) {
        fail('Inserisci almeno un medicinale');
    }
    $tx = $pdo->beginTransaction();
    $st = $pdo->prepare(
        'INSERT INTO ricette (paziente_id, medico_id, tipo, data, luogo, diagnosi, esami, note, created_by)
         VALUES (?,?,?,?,?,?,?,?,?)');
    $st->execute([$paziente['id'], $u['id'], 'elettronica', $data, $luogo, $diagnosi, $esami, $note, $u['id']]);
    $rid = (int)$pdo->lastInsertId();
    salva_farmaci($pdo, $rid, $farmaci);
    $pdo->commit();
    audit_log('create', 'ricetta', $rid, ['tipo' => 'elettronica', 'paziente_id' => $paziente['id']]);
    ok(['id' => $rid]);
}

if ($method === 'POST' && $action === 'cartacea') {
    if ($u['ruolo'] === 'superadmin') fail('Il superamministratore non può registrare ricette cliniche', 403);
    // Ricetta CARTACEA: copia in segreteria con PDF scansionato + prodotti + diagnosi
    $b = $_POST;
    $pid = (int)($b['paziente_id'] ?? 0);
    $paziente = assert_paziente_access($u, $pid);
    $diagnosi = str_field($b, 'diagnosi');
    $note = str_field($b, 'note');
    $data = valid_date($b['data'] ?? date('Y-m-d')) ?: date('Y-m-d');
    if ($diagnosi === '') fail('Indica la diagnosi riportata sulla ricetta');

    // Medico che ha firmato: per segreteria selezionabile, per il medico è lui stesso
    if ($u['ruolo'] === 'medico') {
        $medico_id = (int)$u['id'];
    } else {
        $medico_id = (int)($b['medico_id'] ?? 0);
        $st = $pdo->prepare('SELECT COUNT(*) c FROM utenti WHERE id=? AND ruolo="medico"');
        $st->execute([$medico_id]);
        if (!$st->fetch()['c']) fail('Seleziona il medico che ha firmato la ricetta');
    }

    [$file, $orig] = salva_pdf($u, $paziente);
    $farmaci = is_array($b['farmaci'] ?? null) ? $b['farmaci'] : json_decode($b['farmaci'] ?? '[]', true);
    $farmaci = valida_farmaci_prontuario($pdo, is_array($farmaci) ? $farmaci : []);

    $st = $pdo->prepare(
        'INSERT INTO ricette (paziente_id, medico_id, tipo, data, diagnosi, note, pdf_file, pdf_originale, created_by)
         VALUES (?,?,?,?,?,?,?,?,?)');
    $st->execute([$pid, $medico_id, 'cartacea', $data, $diagnosi, $note, $file, $orig, $u['id']]);
    $rid = (int)$pdo->lastInsertId();
    salva_farmaci($pdo, $rid, $farmaci);
    audit_log('create', 'ricetta', $rid, ['tipo' => 'cartacea', 'paziente_id' => $pid]);
    ok(['id' => $rid]);
}

fail('Azione non valida', 404);

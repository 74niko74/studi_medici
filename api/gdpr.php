<?php
/**
 * gdpr.php — modulo informativa e consenso GDPR (art. 13 Reg. UE 2016/679)
 * per il trattamento dei dati personali e sanitari del paziente.
 * - genera: PDF precompilato con i dati del paziente (da stampare e firmare a mano)
 * - firma: procedura di FIRMA ELETTRONICA gratuita (firma grafica raccolta sul
 *   dispositivo + consensi barrati in schermo): rigenera il PDF con i consensi
 *   marcati, l'immagine della firma e la tracciatura (data/ora, operatore, SHA-256)
 * Salvataggio in uploads/gdpr/ (firme in uploads/gdpr/firme/) e registro in
 * moduli_gdpr + audit log.
 */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/pdf_min.php';

$u = require_login();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

function gdpr_dir(): string { return uploads_dir('gdpr'); }
function gdpr_firme_dir(): string { return uploads_dir('gdpr/firme'); }

/** Dati del paziente + medico di riferimento per la precompilazione. */
function gdpr_paziente(PDO $pdo, int $pid): array {
    $st = $pdo->prepare('SELECT * FROM pazienti WHERE id = ?');
    $st->execute([$pid]);
    $p = $st->fetch();
    if (!$p) fail('Paziente non trovato', 404);
    if ($p['medico_id']) {
        $st = $pdo->prepare('SELECT u.nome_completo, s.nome AS specialita FROM utenti u LEFT JOIN specialita s ON s.id = u.specialita_id WHERE u.id = ?');
        $st->execute([(int)$p['medico_id']]);
        $rif = $st->fetch() ?: [];
    } else {
        $st = $pdo->prepare('SELECT nome FROM specialita WHERE id = ?');
        $st->execute([(int)$p['specialita_id']]);
        $rif = ['specialita' => $st->fetchColumn() ?: null];
    }
    return [$p, $rif];
}

/** Costruisce il modulo. $consensi = [bool,bool,bool,bool] (o null = caselle vuote),
 *  $firmaJpeg = ['data' => bytes, 'w' => px, 'h' => px] o null, $meta = ['data_firma', 'luogo', 'operatore'] */
function gdpr_build(array $p, array $rif, ?array $consensi, ?array $firmaJpeg, array $meta = []): PdfMin {
    $pdf = new PdfMin();
    $x = $pdf->left();
    $w = $pdf->textWidth();
    $nomeCompleto = trim(($p['nome'] ?? '') . ' ' . ($p['cognome'] ?? ''));

    // intestazione
    $pdf->textCentered('STUDIO MEDICO POLISPECIALISTICO', 775, 13, true);
    $pdf->textCentered('Neurologia · Dermatologia · Ginecologia · Cardiologia · e altre specialità', 758, 9);
    $pdf->textLine('Al paziente: ' . $nomeCompleto, $x, 735, 10, true);
    $pdf->setY(725);
    $pdf->separator($x, $w, 1.2);

    $pdf->textCentered("INFORMATIVA AI SENSI DELL'ART. 13 DEL REGOLAMENTO UE 2016/679 (GDPR)", 706, 10.5, true);
    $pdf->textCentered('E CONSENSO AL TRATTAMENTO DEI DATI PERSONALI E SANITARI', 690, 10.5, true);
    $pdf->setY(678);

    // Sezione A — dati del paziente
    $pdf->textLine('SEZIONE A — DATI DEL PAZIENTE (precompilati dal gestionale)', $x, $pdf->getY(), 10, true);
    $righe = [
        'Nome e cognome: ' . $nomeCompleto,
        "Data di nascita: " . ($p['data_nascita'] ? date('d/m/Y', strtotime($p['data_nascita'])) : '__________'),
        'Indirizzo: ' . ($p['indirizzo'] ?: '__________'),
        'Telefono: ' . ($p['telefono'] ?: '__________'),
        'Medico di riferimento: ' . ($rif['nome_completo'] ?? '__________') . ($rif['specialita'] ? ' — ' . $rif['specialita'] : ''),
    ];
    foreach ($righe as $r) $pdf->paragraph($r, $x + 8, $w - 8, 10);
    $pdf->space(4);
    $pdf->separator($x, $w, 0.8);

    // Sezione B — informativa
    $pdf->textLine('SEZIONE B — INFORMATIVA SUL TRATTAMENTO', $x, $pdf->getY(), 10, true);
    $info = [
        ['1. Finalità', "I dati personali (anagrafici e di contatto) e i dati sanitari (diagnosi, farmaci prescritti, documentazione delle visite) sono trattati per: gestione degli appuntamenti, tenuta della cartella clinica, emissione delle ricette e delle prescrizioni, registrazione dei pagamenti e adempimento degli obblighi di legge, contabili e fiscali."],
        ['2. Base giuridica', "Il trattamento è necessario per l'esecuzione degli obblighi legali del Titolare e per la prestazione di assistenza sanitaria (art. 9, par. 2, lett. h) del Regolamento UE 2016/679)."],
        ['3. Modalità e conservazione', "I dati sono trattati su supporto cartaceo ed elettronico con misure minime di sicurezza (Allegato B del D.Lgs. 196/2003 e successive misure di legge). La documentazione clinica è conservata per 10 anni dall'ultima visita; i log di accesso al gestionale per 12 mesi."],
        ['4. Natura del conferimento', "Il conferimento dei dati per le finalità di cui ai punti 1-3 è obbligatorio: il rifiuto rende impossibile la prestazione sanitaria. Il consenso per le finalità della Sezione C, punti 2-4, è facoltativo."],
        ['5. Comunicazione e diffusione', "I dati sono trattati dal personale sanitario e amministrativo autorizzato e incaricato; non sono diffusi. Possono essere comunicati al Servizio Sanitario Nazionale, ad altre strutture sanitarie e a soggetti esercenti attività assicurativa, solo nei limiti delle finalità."],
        ["6. Diritti dell'interessato", "Nei limiti dell'art. 23 del Regolamento UE, è possibile esercitare in qualunque momento i diritti di accesso, rettifica, cancellazione, limitazione, portabilità e opposizione (artt. 15-22), oltre al diritto di revocare il consenso in ogni momento, scrivendo al Titolare. È inoltre previsto il diritto di proporre reclamo al Garante per la protezione dei dati personali (www.garanteprivacy.it)."],
    ];
    foreach ($info as [$tit, $testo]) {
        $pdf->paragraph($tit, $x, $w, 9.5, true);
        $pdf->paragraph($testo, $x + 8, $w - 8, 9.5);
        $pdf->space(4);
    }
    $pdf->separator($x, $w, 0.8);

    // Sezione C — consensi: pagina propria, posizionata nella parte bassa del foglio
    $pdf->newPage();
    $pdf->setY($pdf->getY() - 310); // sezione C nella metà bassa del foglio
    $pdf->textLine('SEZIONE C — CONSENSI (' . ($consensi ? 'espressi in forma elettronica' : 'barrare la casella di proprio interesse') . ')', $x, $pdf->getY(), 10, true);
    $consensiTesto = [
        "1. Ho letto l'informativa di cui alla Sezione B e acconsento al trattamento dei miei dati personali e sanitari per le finalità ivi indicate (obbligatorio).",
        "2. Acconsento alla comunicazione dei miei dati sanitari al SSN, ad altre strutture sanitarie e a soggetti esercenti attività assicurativa, per pratiche di rimborso o certificazioni (facoltativo).",
        "3. Acconsento a ricevere promemoria delle visite appuntate via telefono, SMS o e-mail (facoltativo).",
        "4. Acconsento al trattamento dei miei dati personali per finalità di marketing, sponsorizzazioni o promozioni commerciali (facoltativo).",
    ];
    foreach ($consensiTesto as $i => $testo) {
        $pdf->rect($x + 8, $pdf->getY() + 2, 10, 10);
        if ($consensi && $consensi[$i]) $pdf->textLine('X', $x + 10.5, $pdf->getY() + 3.5, 8, true);
        $pdf->setY($pdf->getY() + 2);
        $pdf->paragraph($testo, $x + 26, $w - 26, 9.5);
        $pdf->space(6);
    }
    $pdf->separator($x, $w, 0.8);

    // Sezione D — firma: pagina dedicata (terza pagina)
    $pdf->newPage();
    $pdf->textLine('SEZIONE D — CONFERMA E FIRME', $x, $pdf->getY(), 10, true);
    $luogo = $meta['luogo'] ?? 'Napoli';
    $pdf->paragraph('Luogo e data: ' . $luogo . ', ' . ($meta['data_firma'] ?? date('d/m/Y')), $x + 8, $w - 8, 10);
    $pdf->space(10);
    $pdf->paragraph("Dichiaro di aver ricevuto l'informativa completa, di averne compreso il contenuto e di compilare questo modulo liberamente.", $x + 8, $w - 8, 9.5);
    $pdf->space(10);

    if ($firmaJpeg) {
        $base = $pdf->getY();
        $pdf->textLine('Firma del paziente (o genitore/tutore):', $x + 8, $base, 10);
        $firmaW = 180.0; $firmaH = min(54.0, $firmaW * $firmaJpeg['h'] / max(1, $firmaJpeg['w']));
        $fx = $x + 220;
        $pdf->line($fx, $base - 2, $fx + $firmaW, $base - 2, 0.7);
        $pdf->jpegImage($firmaJpeg['data'], $firmaJpeg['w'], $firmaJpeg['h'], $fx, $base - $firmaH, $firmaW, $firmaH);
        $pdf->setY($base - $firmaH - 16);
        $pdf->paragraph('Firma elettronica apposta dal paziente (o genitore/tutore) il ' . ($meta['data_firma'] ?? date('d/m/Y')) . ' alle ' . ($meta['ora_firma'] ?? date('H:i')) . ', raccolta tramite il gestionale dello studio da ' . ($meta['operatore'] ?? '—') . '.', $x + 8, $w - 8, 8.5);
    } else {
        $pdf->textLine('Firma del paziente (o genitore/tutore): ____________________', $x + 8, $pdf->getY(), 10);
        $pdf->space(16);
    }
    $pdf->paragraph('Firma del Titolare del trattamento: ____________________', $x + 8, $w - 8, 10);
    $pdf->space(10);
    $pdf->paragraph('Copia digitale del modulo conservata nella cartella GDPR dello studio.', $x + 8, $w - 8, 8);

    return $pdf;
}

if ($method === 'GET' && $action === 'elenco') {
    $pid = (int)($_GET['paziente_id'] ?? 0);
    assert_paziente_access($u, $pid);
    $st = $pdo->prepare(
        'SELECT g.*, u.nome_completo AS generato_da
         FROM moduli_gdpr g LEFT JOIN utenti u ON u.id = g.generato_da
         WHERE g.paziente_id = ? ORDER BY g.id DESC');
    $st->execute([$pid]);
    ok(['moduli' => $st->fetchAll()]);
}

if ($method === 'POST' && ($action === 'genera' || $action === 'firma')) {
    if ($u['ruolo'] === 'superadmin') fail('Il superamministratore non genera documenti clinici', 403);
    $b = input_post();
    $pid = (int)($b['paziente_id'] ?? 0);
    [$p, $rif] = gdpr_paziente($pdo, $pid);

    if ($action === 'genera') {
        $pdf = gdpr_build($p, $rif, null, null, []);
        $nomeFile = sprintf('gdpr_%d_%s.pdf', $pid, date('Ymd_His'));
        $sha = hash('sha256', $pdf->build());
        $bin = $pdf->build();
        if (salva_upload('gdpr', $nomeFile, $bin) === false) fail('Impossibile salvare il modulo GDPR nella cartella dedicata');
        $st = $pdo->prepare('INSERT INTO moduli_gdpr (paziente_id, file, generato_da, sha256) VALUES (?,?,?,?)');
        $st->execute([$pid, $nomeFile, $u['id'], $sha]);
        $gid = (int)$pdo->lastInsertId();
        audit_log('create', 'modulo_gdpr', $gid, ['paziente_id' => $pid, 'file' => $nomeFile]);
        ok(['id' => $gid, 'file' => $nomeFile]);
    }

    // FIRMA ELETTRONICA (gratuita, interna al gestionale)
    $firma = (string)($b['firma'] ?? '');
    if (!preg_match('#^data:image/jpeg;base64,#', $firma)) fail('Firma mancante o non valida');
    $jpeg = base64_decode(substr($firma, strlen('data:image/jpeg;base64,')), true);
    if ($jpeg === false || strlen($jpeg) < 500) fail('Firma non valida');
    // dimensioni reali del JPEG (per l'incorporamento/impostazione nel PDF)
    $gi = @getimagesizefromstring($jpeg);
    if (!$gi) fail('Firma non valida');
    $consensiRaw = $b['consensi'] ?? [];
    $consensi = [];
    foreach ([1, 2, 3, 4] as $i) $consensi[] = (bool)(is_array($consensiRaw) ? ($consensiRaw[$i - 1] ?? false) : false);
    if (!$consensi[0]) fail("Il consenso 1 (trattamento per le finalità sanitarie) è obbligatorio: non si può firmare senza");

    $nomeFirma = sprintf('firma_%d_%s.jpg', $pid, date('Ymd_His'));
    if (salva_upload('gdpr/firme', $nomeFirma, $jpeg) === false) fail('Impossibile salvare la firma');
    $luogo = mb_substr(trim((string)($b['luogo'] ?? 'Napoli')), 0, 80) ?: 'Napoli';

    $pdf = gdpr_build($p, $rif, $consensi, ['data' => $jpeg, 'w' => (int)$gi[0], 'h' => (int)$gi[1]], [
        'luogo' => $luogo, 'data_firma' => date('d/m/Y'), 'ora_firma' => date('H:i'), 'operatore' => $u['nome_completo'],
    ]);
    $bin = $pdf->build();
    $sha = hash('sha256', $bin);
    $nomeFile = sprintf('gdpr_%d_%s.pdf', $pid, date('Ymd_His'));
    if (salva_upload('gdpr', $nomeFile, $bin) === false) fail('Impossibile salvare il modulo firmato');

    // se esiste un modulo non ancora firmato dello stesso paziente generato da questo
    // stesso operatore, lo aggiorno; altrimenti creo una nuova riga
    $st = $pdo->prepare('SELECT id FROM moduli_gdpr WHERE paziente_id = ? AND firma_file IS NULL ORDER BY id DESC LIMIT 1');
    $st->execute([$pid]);
    $esistente = $st->fetchColumn();
    if ($esistente) {
        $st = $pdo->prepare('UPDATE moduli_gdpr SET file=?, firma_file=?, consensi=?, luogo=?, firmato_at=NOW(), sha256=? WHERE id=?');
        $st->execute([$nomeFile, $nomeFirma, implode('', array_map(fn($c) => $c ? '1' : '0', $consensi)), $luogo, $sha, $esistente]);
        $gid = (int)$esistente;
        audit_log('update', 'modulo_gdpr', $gid, ['firma_elettronica' => true, 'paziente_id' => $pid]);
    } else {
        $st = $pdo->prepare('INSERT INTO moduli_gdpr (paziente_id, file, firma_file, consensi, luogo, firmato_at, sha256, generato_da) VALUES (?,?,?,?,?,NOW(),?,?)');
        $st->execute([$pid, $nomeFile, $nomeFirma, implode('', array_map(fn($c) => $c ? '1' : '0', $consensi)), $luogo, $sha, $u['id']]);
        $gid = (int)$pdo->lastInsertId();
        audit_log('create', 'modulo_gdpr', $gid, ['firma_elettronica' => true, 'paziente_id' => $pid]);
    }
    ok(['id' => $gid, 'file' => $nomeFile, 'firma' => $nomeFirma, 'sha256' => $sha]);
}

if ($method === 'GET' && $action === 'scarica') {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT g.file, g.paziente_id FROM moduli_gdpr g WHERE g.id = ?');
    $st->execute([$id]);
    $g = $st->fetch();
    if (!$g) fail('Modulo non trovato', 404);
    assert_paziente_access($u, (int)$g['paziente_id']);
    $path = gdpr_dir() . '/' . basename((string)$g['file']);
    if (!is_file($path)) fail('File non trovato', 404);
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $g['file'] . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

fail('Azione non valida', 404);

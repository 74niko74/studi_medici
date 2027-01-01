<?php
/**
 * run_tests.php — suite di test end-to-end della logica server del gestionale.
 * Esegue gli endpoint reali in-process (sessioni simulate) sul database test.
 * Uso: /Applications/XAMPP/xamppfiles/bin/php tests/run_tests.php
 */
chdir(__DIR__ . '/..');
$config = require __DIR__ . '/../config.php';
$testDbName = getenv('STUDIO_TEST_DB_NAME');
if (!$testDbName) $testDbName = $config['db']['name'] . '_test';
$config['db']['name'] = $testDbName;
$config['db']['host'] = getenv('STUDIO_TEST_DB_HOST') ?: $config['db']['host'];
$config['db']['port'] = (int)(getenv('STUDIO_TEST_DB_PORT') ?: $config['db']['port']);
$config['db']['user'] = getenv('STUDIO_TEST_DB_USER') ?: $config['db']['user'];
$config['db']['pass'] = getenv('STUDIO_TEST_DB_PASS') ?: $config['db']['pass'];
putenv('STUDIO_DB_HOST=' . $config['db']['host']);
putenv('STUDIO_DB_PORT=' . $config['db']['port']);
putenv('STUDIO_DB_NAME=' . $config['db']['name']);
putenv('STUDIO_DB_USER=' . $config['db']['user']);
putenv('STUDIO_DB_PASS=' . $config['db']['pass']);
$GLOBALS['config'] = $config;
require __DIR__ . '/../lib/util.php';
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/auth.php';

$pass = 0; $fail = 0;

/* --pulizia: rimozione residui di test da esecuzioni interrotte.
   Fasce: elimina tutte tranne stanza 1 / lunedì (configurazione reale dello studio).
   Appuntamenti: elimina quelli oltre 180 giorni nel futuro creati dagli utenti demo.
   Utenti/moduli di prova: dr.prova.tmp, moduli "Visita cefalea". */
if (in_array('--stato', $argv ?? [], true)) {
    /* Sola lettura: diagnosi dei residui che possono falsare la suite. */
    $pdo = db();
    echo "Fasce per stanza/giorno:\n";
    foreach ($pdo->query('SELECT stanza, giorno_settimana, ora_inizio, ora_fine, specialita_id, medico_id FROM stanze_fasce ORDER BY stanza, giorno_settimana, ora_inizio')->fetchAll() as $r)
        echo "  St.{$r['stanza']} g{$r['giorno_settimana']} {$r['ora_inizio']}-{$r['ora_fine']} spec={$r['specialita_id']} med={$r['medico_id']}\n";
    echo "Indisponibilità future/attive:\n";
    $rows = $pdo->query('SELECT i.id, u.username, i.data_inizio, i.data_fine, i.motivo FROM indisponibilita i LEFT JOIN utenti u ON u.id=i.medico_id WHERE i.data_fine >= CURDATE() ORDER BY i.data_inizio')->fetchAll();
    if (!$rows) echo "  (nessuna)\n";
    foreach ($rows as $r) echo "  #{$r['id']} {$r['username']} {$r['data_inizio']} → {$r['data_fine']} ({$r['motivo']})\n";
    echo "Appuntamenti oltre +180 giorni:\n";
    $rows = $pdo->query('SELECT a.id, a.data, a.ora, a.stanza, u.username, p.cognome FROM appuntamenti a LEFT JOIN utenti u ON u.id=a.medico_id LEFT JOIN pazienti p ON p.id=a.paziente_id WHERE a.data > DATE_ADD(CURDATE(), INTERVAL 180 DAY) ORDER BY a.data')->fetchAll();
    if (!$rows) echo "  (nessuno)\n";
    foreach ($rows as $r) echo "  #{$r['id']} {$r['data']} {$r['ora']} St.{$r['stanza']} {$r['username']} {$r['cognome']}\n";
    echo "Audit log — fasce (create/aggiornate/eliminate):\n";
    $rows = $pdo->query("SELECT azione, dettagli, created_at, username FROM audit_log WHERE entita = 'fascia_oraria' ORDER BY created_at")->fetchAll();
    if (!$rows) echo "  (nessuna)\n";
    foreach ($rows as $r) echo "  [{$r['created_at']}] {$r['azione']} ({$r['username']}): {$r['dettagli']}\n";
    echo "Utenti:\n";
    foreach ($pdo->query('SELECT id, username, ruolo, nome_completo, specialita_id, attivo FROM utenti ORDER BY ruolo, nome_completo')->fetchAll() as $r)
        echo "  #{$r['id']} {$r['username']} ({$r['ruolo']}, spec {$r['specialita_id']}) {$r['nome_completo']}" . (!$r['attivo'] ? ' [DISATTIVATO]' : '') . "\n";
    exit;
}

if (in_array('--svuota-appuntamenti', $argv ?? [], true)) {
    /* Cancellazione DEFINITIVA di tutti gli appuntamenti e pagamenti (richiesta
       esplicita dell'utente, senza backup). I pagamenti vanno rimossi per la FK
       ON DELETE RESTRICT su appuntamenti. */
    $pdo = db();
    $nPag = $pdo->exec('DELETE FROM pagamenti');
    $nApp = $pdo->exec('DELETE FROM appuntamenti');
    echo "Pagamenti eliminati: $nPag\n";
    echo "Appuntamenti eliminati: $nApp\n";
    exit;
}

if (in_array('--ripristina-fasce', $argv ?? [], true)) {
    /* Ripristina la griglia oraria standard dello studio (dal audit_log: 3 stanze,
       lun–ven, 08:00–13:00 e 15:00–19:00), senza sovrascrivere fasce esistenti.
       Specialità/medico restano da assegnare in UI (l'audit non li registra). */
    $pdo = db();
    $st = $pdo->prepare('INSERT INTO stanze_fasce (stanza, giorno_settimana, ora_inizio, ora_fine, specialita_id, medico_id)
                         SELECT ?,?,?,?,NULL,NULL FROM DUAL
                         WHERE NOT EXISTS (SELECT 1 FROM stanze_fasce WHERE stanza=? AND giorno_settimana=? AND ora_inizio=? AND ora_fine=?)');
    $n = 0;
    foreach ([1, 2, 3] as $stanza) {
        foreach ([1, 2, 3, 4, 5] as $giorno) {
            foreach ([['08:00', '13:00'], ['15:00', '19:00']] as [$ini, $fine]) {
                $st->execute([$stanza, $giorno, $ini, $fine, $stanza, $giorno, $ini, $fine]);
                $n += $st->rowCount();
            }
        }
    }
    echo "Fasce inserite: $n (già presenti e rispettate: " . (30 - $n) . ")\n";
    exit;
}

if (in_array('--pulizia', $argv ?? [], true)) {
    $pdo = db();
    /* Fasce: vengono toccate SOLO con --pulizia-fasce, perché potrebbero essere
       la configurazione reale dello studio e una cancellazione è irreversibile. */
    if (in_array('--pulizia-fasce', $argv ?? [], true)) {
        $pdo->exec("DELETE FROM stanze_fasce WHERE NOT (stanza = 1 AND giorno_settimana = 1)");
        echo "Fasce ridotte a stanza 1 / lunedì (come richiesto).\n";
    } else {
        echo "Fasce orarie NON toccate (usa --pulizia-fasce per azzerarle).\n";
    }
    $pdo->exec("DELETE a FROM appuntamenti a JOIN utenti u2 ON u2.id = a.created_by
                WHERE a.data > DATE_ADD(CURDATE(), INTERVAL 180 DAY)
                  AND u2.username IN ('segreteria','dr.rossi','dr.ssa.bianchi','dr.verdi')");
    $pdo->exec("DELETE a FROM appuntamenti a JOIN pazienti p ON p.id = a.paziente_id WHERE p.cognome = 'Della Prova'");
    $pdo->exec("DELETE pg FROM pagamenti pg JOIN appuntamenti a ON a.id = pg.appuntamento_id JOIN pazienti p ON p.id = a.paziente_id WHERE p.cognome = 'Della Prova'");
    $pdo->exec("DELETE r FROM ricette r JOIN pazienti p ON p.id = r.paziente_id WHERE p.cognome = 'Della Prova'");
    $pdo->exec("DELETE rf FROM ricette_farmaci rf JOIN ricette r ON r.id = rf.ricetta_id JOIN pazienti p ON p.id = r.paziente_id WHERE p.cognome = 'Della Prova'");
    $pdo->exec("DELETE f FROM moduli_farmaci f JOIN moduli m ON m.id = f.modulo_id WHERE m.nome IN ('Visita cefalea', 'Visita cefalea v2')");
    $pdo->exec("DELETE FROM moduli WHERE nome IN ('Visita cefalea', 'Visita cefalea v2')");
    $pdo->exec("DELETE FROM costi_gestione_medici WHERE note LIKE '%test%'");
    $pdo->exec("DELETE FROM accordi_medici WHERE note LIKE '%test%'");
    $pdo->exec("DELETE FROM utenti WHERE username IN ('dr.prova.tmp', 'dr.prova3.tmp')");
    /* Indisponibilità di test: date oltre +300 giorni con motivo dei test della suite
       (ferie/formazione) — residui di esecuzioni interrotte che bloccano le prenotazioni. */
    $pdo->exec("DELETE FROM indisponibilita WHERE data_inizio > DATE_ADD(CURDATE(), INTERVAL 300 DAY)
                AND motivo IN ('ferie', 'formazione')");
    $pdo->exec("DELETE FROM pazienti WHERE cognome = 'Della Prova'");
    echo "Pulizia residui di test completata.\n";
    exit;
}
function check(string $name, bool $cond, string $info = '') {
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS  $name\n"; }
    else { $fail++; echo "FAIL  $name" . ($info ? " — $info" : '') . "\n"; }
}

/** Esegue un endpoint con sessione simulata */
function call(string $endpoint, string $method = 'GET', array $get = [], array $post = [], array $files = [], array $user = []): array {
    $spec = ['endpoint' => $endpoint, 'method' => $method, 'get' => $get, 'post' => $post, 'files' => $files, 'user' => $user, 'csrf' => 'test-csrf-token'];
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/runner.php') . ' ' . escapeshellarg(json_encode($spec)) . ' 2>&1';
    $out = shell_exec($cmd);
    $d = json_decode($out, true);
    return is_array($d) ? $d : ['ok' => false, 'error' => 'Output non JSON: ' . substr($out, 0, 300)];
}

$pdo = db();
$today = date('Y-m-d');

/* utenti di riferimento */
$users = [];
/* La suite usa SOLO i medici reali creati dall'utente (tab Medici): nessuna voce
   fittizia persistente. Se serve un secondo specialista di specialità diversa per
   i test di isolamento, viene creato il solo medico di prova temporaneo
   «dr.prova.tmp», sempre rimosso a fine esecuzione. */
foreach ($pdo->query('SELECT u.*, s.nome AS specialita FROM utenti u LEFT JOIN specialita s ON s.id=u.specialita_id') as $u) $users[$u['username']] = $u;

/* Autopianzia: residui di esecuzioni precedenti interrotte (pazienti di test,
   medico di prova, moduli di prova) */
$pdo->exec("DELETE a FROM appuntamenti a JOIN utenti m ON m.id = a.medico_id WHERE m.username IN ('dr.prova.tmp', 'dr.prova3.tmp')");
$pdo->exec("DELETE f FROM moduli_farmaci f JOIN moduli m ON m.id = f.modulo_id WHERE m.nome IN ('Visita cefalea', 'Visita cefalea v2')");
$pdo->exec("DELETE FROM moduli WHERE nome IN ('Visita cefalea', 'Visita cefalea v2')");
$pdo->exec("DELETE a FROM appuntamenti a\n            JOIN pazienti p ON p.id = a.paziente_id\n            JOIN utenti u2 ON u2.id = a.created_by\n            WHERE a.data > DATE_ADD(CURDATE(), INTERVAL 180 DAY)\n              AND u2.username IN ('segreteria','dr.rossi','dr.ssa.bianchi','dr.verdi')\n              AND p.cognome IN ('Conti','Esposito','Russo','De Luca','Ferrara')");
$pdo->exec("DELETE FROM utenti WHERE username IN ('dr.prova.tmp', 'dr.prova3.tmp')");
$pdo->exec("DELETE rf FROM ricette_farmaci rf JOIN ricette r ON r.id=rf.ricetta_id JOIN pazienti p ON p.id=r.paziente_id WHERE p.cognome = 'Della Prova'");
$pdo->exec("DELETE r FROM ricette r JOIN pazienti p ON p.id=r.paziente_id WHERE p.cognome = 'Della Prova'");
$pdo->exec("DELETE pg FROM pagamenti pg JOIN appuntamenti a ON a.id=pg.appuntamento_id JOIN pazienti p ON p.id=a.paziente_id WHERE p.cognome = 'Della Prova'");
$pdo->exec("DELETE a FROM appuntamenti a JOIN pazienti p ON p.id=a.paziente_id WHERE p.cognome = 'Della Prova'");
$pdo->exec("DELETE FROM pazienti WHERE cognome = 'Della Prova'");
$pdo->exec("DELETE FROM accordi_medici WHERE note IN ('Accordo test superadmin', 'Aggiornato')");
$pdo->exec("DELETE FROM costi_studio WHERE note = 'Spese test mensili'");

/* Data appuntamenti isolata a +1 anno: mai sul calendario reale, e su un giorno
   della settimana SENZA fasce orarie configurate (così i test non collidono con
   la programmazione reale dello studio). */
$fasceWd = array_map(fn($r) => (int)$r['giorno_settimana'], $pdo->query('SELECT DISTINCT giorno_settimana FROM stanze_fasce')->fetchAll());
$freeDate = function (int $offset) use ($pdo, $fasceWd): string {
    for ($i = $offset; $i < $offset + 7; $i++) {
        $d = date('Y-m-d', strtotime("+$i days"));
        if (!in_array((int)date('N', strtotime($d)), $fasceWd, true)) return $d;
    }
    return date('Y-m-d', strtotime("+$offset days"));
};
$testDate = $freeDate(365);
$unavGiorno = $freeDate(372); // primo giorno libero dopo testDate (per i test di indisponibilità)
if ($testDate === $unavGiorno) $unavGiorno = date('Y-m-d', strtotime($unavGiorno . ' +1 day'));
$today = $testDate; // tutte le sezioni successive lavorano sulla data di test

$segreteria = ['id' => (int)$users['segreteria']['id'], 'username' => 'segreteria', 'ruolo' => 'segreteria', 'nome_completo' => 'Segreteria Studio', 'specialita_id' => null, 'specialita' => null];
$superadmin = null;
if (isset($users['superadmin'])) {
  $superadmin = ['id' => (int)$users['superadmin']['id'], 'username' => 'superadmin', 'ruolo' => 'superadmin', 'nome_completo' => 'Super Amministratore', 'specialita_id' => null, 'specialita' => null];
}

/* Medico principale = primo medico reale attivo */
$mediciReal = $pdo->query('SELECT u.*, s.nome AS specialita FROM utenti u JOIN specialita s ON s.id=u.specialita_id WHERE u.ruolo="medico" AND u.attivo=1 ORDER BY u.id')->fetchAll();
if (!count($mediciReal)) {
  echo "NESSUN MEDICO ATTIVO: crea i medici dal tab Medici e rilancia la suite.\n";
  exit(1);
}
$mA = $mediciReal[0];
$rossi = ['id' => (int)$mA['id'], 'username' => $mA['username'], 'ruolo' => 'medico', 'nome_completo' => $mA['nome_completo'], 'specialita_id' => (int)$mA['specialita_id'], 'specialita' => $mA['specialita']];
$checkMedicoHash = $users[$mA['username']]['password_hash'] ?? '';

/* Secondo medico di specialità diversa: reale se esiste, altrimenti di prova temporaneo */
$mB = null;
foreach ($mediciReal as $m) if ((int)$m['specialita_id'] !== (int)$mA['specialita_id']) { $mB = $m; break; }
if ($mB) {
  $bianchi = ['id' => (int)$mB['id'], 'username' => $mB['username'], 'ruolo' => 'medico', 'nome_completo' => $mB['nome_completo'], 'specialita_id' => (int)$mB['specialita_id'], 'specialita' => $mB['specialita']];
} else {
  $spAlt = $pdo->query('SELECT id, nome FROM specialita WHERE id <> ' . (int)$mA['specialita_id'] . ' ORDER BY id LIMIT 1')->fetch();
  $st = $pdo->prepare('INSERT INTO utenti (username, password_hash, ruolo, nome_completo, specialita_id, attivo, telefono) VALUES ("dr.prova.tmp", ?, "medico", "Dr. Prova Temp", ?, 1, "fixture-test")');
  $st->execute([password_hash('segreto1', PASSWORD_DEFAULT), $spAlt['id']]);
  $tmpId = (int)$pdo->lastInsertId();
  $bianchi = ['id' => $tmpId, 'username' => 'dr.prova.tmp', 'ruolo' => 'medico', 'nome_completo' => 'Dr. Prova Temp', 'specialita_id' => (int)$spAlt['id'], 'specialita' => $spAlt['nome']];
}

/* ---------- 1. Autenticazione ---------- */
check('password_hash della segreteria valido (bcrypt)', strlen($users['segreteria']['password_hash']) === 60 && str_starts_with($users['segreteria']['password_hash'], '$2y$'));
$checkMedicoHash = $users[$mA['username']]['password_hash'] ?? '';
check('password_hash del medico valido (bcrypt)', strlen($checkMedicoHash) === 60 && str_starts_with($checkMedicoHash, '$2y$'));
check('password errata rifiutata', !password_verify('sbagliata', $users['segreteria']['password_hash']));
$r = call('api/auth.php', 'GET', ['action' => 'me'], user: []);
check('me senza sessione → 401', ($r['error'] ?? '') === 'Non autenticato' && !isset($r['utente']));

/* ---------- Superamministratore e accordi commerciali ---------- */
if ($superadmin) {
  $r = call('api/accordi.php', 'GET', ['action' => 'medici'], user: $superadmin);
  check('superadmin lista medici per accordi', $r['ok'] === true && count($r['medici'] ?? []) >= 1);
  $r = call('api/accordi.php', 'POST', ['action' => 'create'], post: [
    'medico_id' => $rossi['id'], 'tipo' => 'misto', 'percentuale' => 35,
    'importo_fisso' => 250, 'data_inizio' => date('Y-m-d'), 'data_fine' => null,
    'note' => 'Accordo test superadmin', 'attivo' => 1
  ], user: $superadmin);
  $testAccordoId = (int)($r['id'] ?? 0);
  check('superadmin crea accordo commerciale', $r['ok'] === true && $testAccordoId > 0, $r['error'] ?? '');
  $r = call('api/accordi.php', 'POST', ['action' => 'update'], post: [
    'id' => $testAccordoId, 'medico_id' => $rossi['id'], 'tipo' => 'percentuale',
    'percentuale' => 40, 'importo_fisso' => 0, 'data_inizio' => date('Y-m-d'),
    'data_fine' => null, 'note' => 'Aggiornato', 'attivo' => 1
  ], user: $superadmin);
  check('superadmin modifica accordo commerciale', $r['ok'] === true);
  $r = call('api/accordi.php', 'GET', ['action' => 'list'], user: $superadmin);
  check('superadmin legge accordi commerciali', $r['ok'] === true && count(array_filter($r['accordi'] ?? [], fn($a) => (int)$a['id'] === $testAccordoId)) === 1);
  $r = call('api/accordi.php', 'POST', ['action' => 'create'], post: ['medico_id' => $rossi['id'], 'tipo' => 'fisso', 'importo_fisso' => 100, 'data_inizio' => date('Y-m-d')], user: $segreteria);
  check('accordi negati alla segreteria', $r['ok'] === false);
  $r = call('api/pazienti.php', 'POST', ['action' => 'create'], post: ['specialita_id' => $rossi['specialita_id'], 'nome' => 'Blocco', 'cognome' => 'Superadmin'], user: $superadmin);
  check('superadmin non modifica pazienti', $r['ok'] === false);
  $r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => 0, 'medico_id' => $rossi['id'], 'stanza' => 1, 'data' => date('Y-m-d'), 'ora' => '18:00'], user: $superadmin);
  check('superadmin non modifica appuntamenti', $r['ok'] === false);
}

/* ---------- 2. Permessi per specialità ---------- */
$r = call('api/pazienti.php', 'POST', ['action' => 'create'], post: ['specialita_id' => $rossi['specialita_id'], 'nome' => 'Test', 'cognome' => 'Della Prova', 'indirizzo' => 'Via Test 1', 'telefono' => '333 0000000'], user: $rossi);
check('creazione paziente (specialità forzata per il medico)', $r['ok'] === true && $r['id'] > 0);
$testPz = (int)$r['id'];
$spAltro = $pdo->query('SELECT id FROM specialita WHERE id <> ' . (int)$rossi['specialita_id'] . ' ORDER BY id LIMIT 1')->fetchColumn();
$r = call('api/pazienti.php', 'POST', ['action' => 'create'], post: ['specialita_id' => $spAltro, 'nome' => 'Altra', 'cognome' => 'Della Prova'], user: $segreteria);
$testPzAltro = (int)$r['id'];
$r = call('api/pazienti.php', 'GET', ['action' => 'list'], user: $rossi);
$onlyNeuro = array_unique(array_column($r['pazienti'] ?? [], 'specialita'));
check('medico vede solo la sua specialità', $r['ok'] === true && (count($onlyNeuro) === 0 || $onlyNeuro === [$rossi['specialita']]), json_encode($onlyNeuro));
check('segreteria vede tutte le specialità', ($r = call('api/pazienti.php', 'GET', ['action' => 'list'], user: $segreteria))['ok'] === true && count(array_unique(array_column($r['pazienti'], 'specialita'))) > 1);

$r = call('api/pazienti.php', 'GET', ['action' => 'get', 'id' => $testPzAltro], user: $rossi);
check('medico NON accede a paziente non a suo carico', $r['ok'] === false && str_contains($r['error'], 'a tuo carico'), $r['error'] ?? '');
$r = call('api/pazienti.php', 'GET', ['action' => 'get', 'id' => $testPz], user: $rossi);
check('medico accede a paziente della sua specialità', $r['ok'] === true);

/* ---------- 3. CRUD paziente ---------- */
$r = call('api/pazienti.php', 'POST', ['action' => 'update'], post: ['id' => $testPz, 'nome' => 'Testino', 'cognome' => 'Della Prova', 'indirizzo' => 'Via Test 2', 'telefono' => '333 1111111'], user: $segreteria);
check('modifica paziente (segreteria)', $r['ok'] === true);
$row = $pdo->query("SELECT nome, indirizzo, telefono FROM pazienti WHERE id=$testPz")->fetch();
check('dati aggiornati a DB', $row['nome'] === 'Testino' && $row['indirizzo'] === 'Via Test 2');
$r = call('api/pazienti.php', 'POST', ['action' => 'create'], post: ['specialita_id' => $rossi['specialita_id'], 'nome' => '', 'cognome' => ''], user: $rossi);
check('nome/cognome obbligatori', $r['ok'] === false);

/* ---------- 4. Ricetta elettronica ---------- */
$farmaci = [
    ['prodotto' => 'Tachipirina', 'dosaggio' => '1000 mg', 'quantita' => '1 confezione', 'istruzioni' => '1 cp 3 volte al dì'],
    ['prodotto' => 'Oki', 'dosaggio' => '', 'quantita' => '', 'istruzioni' => 'se dolore'],
];
$r = call('api/ricette.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'data' => $today, 'diagnosi' => 'cefalea tensiva', 'note' => 'controllo 2 settimane', 'farmaci' => $farmaci], user: $rossi);
check('ricetta elettronica creata dal medico', $r['ok'] === true && $r['id'] > 0);
$rxEl = (int)$r['id'];
$r = call('api/ricette.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'diagnosi' => 'x', 'farmaci' => $farmaci], user: $segreteria);
check('ricetta elettronica NEGATA alla segreteria', $r['ok'] === false && str_contains($r['error'], 'riservate'));
$r = call('api/ricette.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'diagnosi' => 'x', 'farmaci' => [['prodotto' => ' ']]], user: $rossi);
check('ricetta senza farmaci validi rifiutata', $r['ok'] === false);
$n = $pdo->query("SELECT COUNT(*) c FROM ricette_farmaci WHERE ricetta_id=$rxEl")->fetch()['c'];
check('2 farmaci salvati a DB', (int)$n === 2, "n=$n");
$r = call('api/ricette.php', 'GET', ['action' => 'get', 'id' => $rxEl], user: $rossi);
check('lettura ricetta con farmaci', $r['ok'] === true && count($r['ricetta']['farmaci']) === 2);
$r = call('api/ricette.php', 'GET', ['action' => 'get', 'id' => $rxEl], user: $bianchi);
check('ricetta di altra specialità negata al medico esterno', $r['ok'] === false);

/* ---------- 5. Ricetta cartacea con PDF ---------- */
$pdf = tempnam(sys_get_temp_dir(), 'rz') . '.pdf';
file_put_contents($pdf, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\nxref\n0 4\ntrailer<</Size 4/Root 1 0 R>>\n%%EOF");
$r = call('api/ricette.php', 'POST', ['action' => 'cartacea'], post: [
    'paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'data' => $today,
    'diagnosi' => 'lombalgia', 'farmaci' => [['prodotto' => 'Brufen', 'dosaggio' => '600 mg', 'quantita' => '20 cp', 'istruzioni' => '1 ogni 8 ore']]
], files: ['pdf' => ['name' => 'ricetta_scan.pdf', 'type' => 'application/pdf', 'tmp_name' => $pdf, 'error' => UPLOAD_ERR_OK, 'size' => filesize($pdf)]], user: $segreteria);
check('ricetta cartacea con PDF registrata dalla segreteria', $r['ok'] === true && $r['id'] > 0, $r['error'] ?? '');
$rxCa = (int)($r['id'] ?? 0);
$row = $pdo->query("SELECT tipo, pdf_file, pdf_originale, medico_id FROM ricette WHERE id=$rxCa")->fetch();
check('cartacea: tipo, file e medico firmatario a DB', $row && $row['tipo'] === 'cartacea' && $row['pdf_file'] && $row['pdf_originale'] === 'ricetta_scan.pdf' && (int)$row['medico_id'] === (int)$rossi['id']);
check('PDF salvato su disco', $row && is_file($GLOBALS['config']['app']['uploads_dir'] . '/' . $row['pdf_file']));
// file non-PDF rifiutato
$bad = tempnam(sys_get_temp_dir(), 'bad') . '.pdf';
file_put_contents($bad, 'questo non è un pdf');
$r = call('api/ricette.php', 'POST', ['action' => 'cartacea'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'diagnosi' => 'x'], files: ['pdf' => ['name' => 'f.pdf', 'tmp_name' => $bad, 'error' => UPLOAD_ERR_OK, 'size' => 21]], user: $segreteria);
check('upload non-PDF rifiutato', $r['ok'] === false && str_contains($r['error'], 'PDF'));

/* ---------- 6. Appuntamenti e conflitti stanza ---------- */
$createdApps = [];
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 2, 'data' => $today, 'ora' => '10:00', 'durata_min' => 30, 'motivo' => 'prima visita', 'importo' => 80], user: $segreteria);
check('creazione appuntamento (segreteria, importo 80)', $r['ok'] === true && $r['id'] > 0, $r['error'] ?? '');
$app1 = (int)$r['id']; $createdApps[] = $app1;
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 2, 'data' => $today, 'ora' => '10:15', 'durata_min' => 30], user: $segreteria);
check('sovrapposizione stessa stanza BLOCCATA', $r['ok'] === false && str_contains($r['error'], 'occupata'));
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 3, 'data' => $today, 'ora' => '10:00', 'durata_min' => 30], user: $segreteria);
check('stesso orario in altra stanza CONSENTITO', $r['ok'] === true);
$app2 = (int)$r['id']; $createdApps[] = $app2;
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 2, 'data' => $today, 'ora' => '10:30', 'durata_min' => 30], user: $segreteria);
check('slot consecutivo libero CONSENTITO', $r['ok'] === true);
$app3 = (int)$r['id']; $createdApps[] = $app3;
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['medico_id' => $rossi['id'], 'stanza' => 1, 'data' => $today, 'ora' => '10:00'], user: $segreteria);
check('senza paziente rifiutato (segreteria)', $r['ok'] === false);
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['medico_id' => $bianchi['id'], 'stanza' => 1, 'data' => $today, 'ora' => '15:00', 'paziente_id' => $testPz], user: $rossi);
check('medico non prenota per altro medico (forzato a se stesso)', $r['ok'] === true, $r['error'] ?? '');
$app4 = (int)$r['id']; $createdApps[] = $app4;
$who = $pdo->query("SELECT medico_id FROM appuntamenti WHERE id=$app4")->fetch()['medico_id'];
check('prenotazione del medico assegnata a lui', (int)$who === (int)$rossi['id']);
$r = call('api/appuntamenti.php', 'POST', ['action' => 'update'], post: ['id' => $app1, 'paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 2, 'data' => $today, 'ora' => '10:30', 'durata_min' => 30, 'importo' => 90, 'stato' => 'confermato'], user: $segreteria);
check('spostamento appuntamento su slot occupato da app3 BLOCCATO', $r['ok'] === false && str_contains($r['error'], 'occupata'));
$r = call('api/appuntamenti.php', 'POST', ['action' => 'update'], post: ['id' => $app1, 'paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 2, 'data' => $today, 'ora' => '11:00', 'durata_min' => 30, 'importo' => 90, 'stato' => 'confermato'], user: $segreteria);
check('spostamento su slot libero OK', $r['ok'] === true);
$row = $pdo->query("SELECT importo, ora FROM appuntamenti WHERE id=$app1")->fetch();
check('importo aggiornato a 90 e ora a 11:00', (float)$row['importo'] === 90.0 && $row['ora'] === '11:00:00', json_encode($row));

/* ---------- 7. Pagamenti e insoluti ---------- */
$r = call('api/appuntamenti.php', 'POST', ['action' => 'pay'], post: ['id' => $app1, 'importo' => 100], user: $segreteria);
check('pagamento > residuo rifiutato', $r['ok'] === false && str_contains($r['error'], 'residuo'));
$r = call('api/appuntamenti.php', 'POST', ['action' => 'pay'], post: ['id' => $app1, 'importo' => 30], user: $segreteria);
check('pagamento parziale 30 OK', $r['ok'] === true && (float)$r['appuntamento']['pagato'] === 30.0, $r['error'] ?? '');
$r = call('api/appuntamenti.php', 'POST', ['action' => 'pay'], post: ['id' => $app1, 'importo' => 60], user: $segreteria);
check('saldo residuo 60 OK', $r['ok'] === true && (float)$r['appuntamento']['pagato'] === 90.0, $r['error'] ?? '');
$r = call('api/appuntamenti.php', 'POST', ['action' => 'pay'], post: ['id' => $app1, 'importo' => 5], user: $rossi);
check('pagamento NEGATO al medico', $r['ok'] === false && str_contains($r['error'], 'segreteria'));
$r = call('api/appuntamenti.php', 'GET', ['action' => 'pagamenti', 'id' => $app1], user: $segreteria);
check('storico pagamenti completo (2 incassi)', $r['ok'] === true && count($r['pagamenti']) === 2);
$sum = $pdo->query("SELECT COALESCE(SUM(importo),0) s FROM pagamenti WHERE appuntamento_id=$app1")->fetch()['s'];
check('somma pagamenti = pagato', (float)$sum === 90.0);
$r = call('api/report.php', 'GET', ['action' => 'ultimi_pagamenti'], user: $segreteria);
$diTest = array_values(array_filter($r['pagamenti'] ?? [], fn($x) => (int)$x['appuntamento_id'] === $app1));
check('storico ultimi pagamenti con dettagli visita/paziente', $r['ok'] === true && count($diTest) === 2 && $diTest[0]['paz_cognome'] === 'Della Prova' && isset($diTest[0]['visita_data'], $diTest[0]['specialita']), json_encode($r['pagamenti'] ?? []));

/* ---------- Report commerciale mensile superadmin ---------- */
if ($superadmin) {
  $reportMese = substr($testDate, 0, 7);
  $r = call('api/costi_studio.php', 'POST', ['action' => 'create'], post: [
    'categoria' => 'Luce', 'importo' => 300,
    'data_inizio' => $testDate, 'data_fine' => $testDate,
    'note' => 'Spese test mensili'
  ], user: $superadmin);
  $testCostoStudioId = (int)($r['id'] ?? 0);
  check('superadmin registra costo vivo dello studio', $r['ok'] === true && $testCostoStudioId > 0, $r['error'] ?? '');
  $r = call('api/report_medico.php', 'POST', ['action' => 'generate'], post: [
    'medico_id' => $rossi['id'], 'da' => $testDate, 'a' => $testDate
  ], user: $superadmin);
  check('superadmin genera report mensile medico', $r['ok'] === true && isset($r['report']['totali']), $r['error'] ?? '');
  check('report mensile include appuntamenti e insoluti', isset($r['report']['appuntamenti']) && isset($r['report']['totali']['insoluto']) && isset($r['report']['totali']['margine_studio']), json_encode($r));
  $r = call('api/report_medico.php', 'GET', ['action' => 'report', 'medico_id' => $rossi['id'], 'da' => $testDate, 'a' => $testDate], user: $superadmin);
  check('report per date rileggibile dal database', $r['ok'] === true && isset($r['report']['periodo']['da'], $r['report']['periodo']['a']) && isset($r['report']['periodo_ore']), $r['error'] ?? '');
  $r = call('api/report_medico.php', 'POST', ['action' => 'generate'], post: ['medico_id' => $rossi['id'], 'da' => $testDate, 'a' => $testDate], user: $segreteria);
  check('report mensile negato alla segreteria', $r['ok'] === false);
}

/* ---------- 8. Report ---------- */
$r = call('api/report.php', 'GET', ['da' => $testDate, 'a' => $testDate], user: $segreteria);
check('report: totale visite coerente', $r['ok'] === true && (int)$r['totali']['visite_totali'] === 4);
check('report: insoluti = 0 (tutto saldato)', (float)$r['totali']['insoluti'] === 0.0);
$prod = array_column($r['top_prodotti'], 'n_prescrizioni', 'prodotto');
check('report: Tachipirina e Brufen tra i prescritti', isset($prod['Tachipirina'], $prod['Brufen']));
$neuroRow = null;
foreach ($r['visite_specialita'] as $v) if ($v['specialita'] === $rossi['specialita']) $neuroRow = $v;
check("report: visite per specialità {$rossi['specialita']} = 4", $neuroRow && (int)$neuroRow['visite'] === 4, json_encode($neuroRow));

/* filtri del report: per medico e per specialità (tutti i medici della specialità) */
// secondo medico della STESSA specialità del principale: se il filtro per specialità
// funziona, le sue visite compaiono nel report della specialità insieme a quelle del principale
$st = $pdo->prepare('INSERT INTO utenti (username, password_hash, ruolo, nome_completo, specialita_id, attivo, telefono) VALUES ("dr.prova3.tmp", ?, "medico", "Dr. Prova Tre", ?, 1, "fixture-test")');
$st->execute([password_hash('segreto1', PASSWORD_DEFAULT), (int)$rossi['specialita_id']]);
$mCid = (int)$pdo->lastInsertId();
// data dedicata (futura, giorno senza fasce, lontana da tutti gli altri range di test):
// la visita fixture non deve interferire con i test su calendario/disponibilità di $testDate
$reportDate = $freeDate(500);
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['medico_id' => $mCid, 'paziente_id' => $testPz, 'stanza' => 3, 'data' => $reportDate, 'ora' => '17:00', 'durata_min' => 30, 'importo' => 50, 'stato' => 'confermato'], user: $segreteria);
$appC = (int)($r['id'] ?? 0); $createdApps[] = $appC;
check('report: creata visita del secondo medico della stessa specialità', $r['ok'] === true && $appC > 0, $r['error'] ?? '');
// la saldo subito: non deve contaminare i test sugli insoluti della suite
call('api/appuntamenti.php', 'POST', ['action' => 'pay'], post: ['id' => $appC, 'importo' => 50], user: $segreteria);
$r = call('api/report.php', 'GET', ['da' => $testDate, 'a' => $reportDate, 'medico_id' => $rossi['id']], user: $segreteria);
check('report: filtro per medico → solo le sue 4 visite (nel range ci sono anche quelle dell\'altro)', (int)($r['totali']['visite_totali'] ?? 0) === 4, json_encode($r['totali'] ?? []));
$r = call('api/report.php', 'GET', ['da' => $testDate, 'a' => $reportDate, 'medico_id' => $mCid], user: $segreteria);
check('report: filtro per medico → solo le visite del medico scelto (1)', (int)($r['totali']['visite_totali'] ?? 0) === 1, json_encode($r['totali'] ?? []));
$r = call('api/report.php', 'GET', ['da' => $reportDate, 'a' => $reportDate, 'specialita_id' => (int)$rossi['specialita_id']], user: $segreteria);
check('report: filtro per specialità → anche le visite dell\'altro medico della stessa specialità (1)', (int)($r['totali']['visite_totali'] ?? 0) === 1, json_encode($r['totali'] ?? []));
$r = call('api/report.php', 'GET', ['da' => $testDate, 'a' => $reportDate, 'specialita_id' => (int)$rossi['specialita_id']], user: $segreteria);
check('report: filtro per specialità → TUTTI i medici della specialità (4+1=5)', (int)($r['totali']['visite_totali'] ?? 0) === 5, json_encode($r['totali'] ?? []));
$r = call('api/report.php', 'GET', ['da' => $reportDate, 'a' => $reportDate, 'specialita_id' => (int)$bianchi['specialita_id']], user: $segreteria);
$atteseAltro = null;
foreach ($r['visite_specialita'] as $v) if ($v['specialita'] === $bianchi['specialita']) $atteseAltro = (int)$v['visite'];
check('report: filtro per specialità = visite reali di quella specialità', (int)($r['totali']['visite_totali'] ?? -1) === ($atteseAltro ?? 0), json_encode($r['totali'] ?? []));
$r = call('api/report.php', 'GET', ['da' => $testDate, 'a' => $reportDate, 'medico_id' => $rossi['id'], 'specialita_id' => (int)$rossi['specialita_id']], user: $segreteria);
check('report: filtri combinati medico + specialità', (int)($r['totali']['visite_totali'] ?? 0) === 4, json_encode($r['totali'] ?? []));
// scoping sui pazienti di test: le visite insolute REALI dello studio non devono influenzare la suite
$r = call('api/report.php', 'GET', ['action' => 'visite', 'stato' => 'insoluti', 'q' => 'Della Prova', 'da' => $testDate, 'a' => $testDate], user: $segreteria);
check('report: elenco insoluti vuoto dopo saldi', $r['ok'] === true && count($r['visite']) === 0, json_encode($r['visite'] ?? []));
// un insoluto di proposito
call('api/appuntamenti.php', 'POST', ['action' => 'pay'], post: ['id' => $app2, 'importo' => 0], user: $segreteria);
call('api/appuntamenti.php', 'POST', ['action' => 'update'], post: ['id' => $app2, 'paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 3, 'data' => $today, 'ora' => '10:00', 'durata_min' => 30, 'importo' => 70, 'stato' => 'confermato'], user: $segreteria);
$r = call('api/report.php', 'GET', ['action' => 'visite', 'stato' => 'insoluti', 'q' => 'Della Prova', 'da' => $testDate, 'a' => $testDate], user: $segreteria);
check('report: insoluto di 70 € rilevato', $r['ok'] === true && count($r['visite']) === 1 && round((float)$r['visite'][0]['importo'] - (float)$r['visite'][0]['pagato'], 2) === 70.0, json_encode($r['visite'] ?? []));

/* ---------- 9. Ricerca e filtri ---------- */
$r = call('api/pazienti.php', 'GET', ['action' => 'list', 'q' => 'Della Prova'], user: $segreteria);
// i fixture «Della Prova» sono tra i risultati: il paziente di test deve esserci ed essere quello col nome Testino
check('ricerca paziente per cognome', in_array($testPz, array_map(fn($p) => (int)$p['id'], $r['pazienti'])) && count(array_filter($r['pazienti'], fn($p) => $p['nome'] === 'Testino')) === 1);
$r = call('api/pazienti.php', 'GET', ['action' => 'list', 'q' => 'Testino Della'], user: $segreteria);
check('ricerca paziente nome+cognome indipendentemente dall’ordine', in_array($testPz, array_map(fn($p) => (int)$p['id'], $r['pazienti'] ?? [])), json_encode($r));
$r = call('api/pazienti.php', 'GET', ['action' => 'list', 'q' => 'Testino Della', 'specialita_id' => $rossi['specialita_id']], user: $segreteria);
check('ricerca paziente applica il filtro specialità separatamente', in_array($testPz, array_map(fn($p) => (int)$p['id'], $r['pazienti'] ?? [])), json_encode($r));
$r = call('api/pazienti.php', 'GET', ['action' => 'list', 'q' => 'Cardiologia', 'specialita_id' => $rossi['specialita_id']], user: $segreteria);
check('nome della specialità escluso dalla ricerca testuale', count($r['pazienti'] ?? []) === 0, json_encode($r));
$r = call('api/appuntamenti.php', 'GET', ['action' => 'list', 'from' => $today, 'to' => $today], user: $segreteria);
check('calendario del giorno: 4 appuntamenti', count($r['appuntamenti']) === 4);
$r = call('api/appuntamenti.php', 'GET', ['action' => 'list', 'from' => $today, 'to' => $today, 'medico_id' => $rossi['id']], user: $segreteria);
check('filtro calendario per medico', count($r['appuntamenti']) === 4);
$r = call('api/appuntamenti.php', 'GET', ['action' => 'list', 'from' => $today, 'to' => $today], user: $bianchi);
// il medico vede SOLO i propri: bianchi (specialità diversa) non vede i 4 appuntamenti di rossi
check('calendario: medico vede solo i propri', count($r['appuntamenti']) === 0, 'bianchi ne vede ' . count($r['appuntamenti']));
$r = call('api/appuntamenti.php', 'GET', ['action' => 'list', 'from' => $today, 'to' => $today], user: $rossi);
check('calendario: medico vede i suoi appuntamenti', count($r['appuntamenti']) === 4, 'rossi ne vede ' . count($r['appuntamenti']));

/* ---------- 10. Eliminazione appuntamento ---------- */
$r = call('api/appuntamenti.php', 'POST', ['action' => 'delete'], post: ['id' => $app1], user: $bianchi);
check('medico elimina un appuntamento altrui NEGATO', $r['ok'] === false && str_contains($r['error'], 'solo i tuoi'));
$r = call('api/appuntamenti.php', 'POST', ['action' => 'delete'], post: ['id' => $app3], user: $segreteria);
check('segreteria elimina appuntamento', $r['ok'] === true);

/* ---------- 11. Studio: anagrafica medici ---------- */
$r = call('api/studi.php', 'GET', ['action' => 'medici'], user: $rossi);
check('lista medici leggibile', $r['ok'] === true && count($r['medici']) >= 1);
$r = call('api/studi.php', 'POST', ['action' => 'medico_create'], post: ['username' => 'dr.prova2.tmp', 'password' => 'segreto1', 'nome_completo' => 'Dr. Prova Due', 'specialita_id' => $rossi['specialita_id'], 'telefono' => '081 5550000', 'email' => 'prova@studio.it'], user: $segreteria);
check('creazione medico con specialità e contatti', $r['ok'] === true && $r['id'] > 0, $r['error'] ?? '');
$testMedicoId = (int)($r['id'] ?? 0);
$hash = $pdo->query("SELECT password_hash, attivo, telefono, email FROM utenti WHERE id=$testMedicoId")->fetch();
check('password hashata, attivo e contatti a DB', $hash && password_verify('segreto1', $hash['password_hash']) && (int)$hash['attivo'] === 1 && $hash['telefono'] === '081 5550000' && $hash['email'] === 'prova@studio.it');
$r = call('api/studi.php', 'POST', ['action' => 'medico_create'], post: ['username' => 'dr.mailerr', 'password' => 'segreto1', 'nome_completo' => 'X', 'specialita_id' => $rossi['specialita_id'], 'email' => 'non-una-email'], user: $segreteria);
check('email non valida rifiutata', $r['ok'] === false);
$r = call('api/studi.php', 'POST', ['action' => 'medico_create'], post: ['username' => 'dr.prova2.tmp', 'password' => 'segreto1', 'nome_completo' => 'Dup', 'specialita_id' => $rossi['specialita_id']], user: $segreteria);
check('username duplicato rifiutato', $r['ok'] === false);
$r = call('api/studi.php', 'POST', ['action' => 'medico_create'], post: ['username' => 'dr.corta', 'password' => 'abc', 'nome_completo' => 'X', 'specialita_id' => $rossi['specialita_id']], user: $segreteria);
check('password corta rifiutata', $r['ok'] === false);
$r = call('api/studi.php', 'POST', ['action' => 'medico_create'], post: ['username' => 'dr.x.tmp', 'password' => 'segreto1', 'nome_completo' => 'X', 'specialita_id' => $rossi['specialita_id']], user: $rossi);
check('creazione medico NEGATA al medico', $r['ok'] === false);
$r = call('api/studi.php', 'POST', ['action' => 'medico_update'], post: ['id' => $testMedicoId, 'attivo' => 0, 'password' => 'nuovapw1', 'telefono' => '081 5559999', 'email' => 'nuova@studio.it'], user: $segreteria);
check('disattivazione medico + cambio password e contatti', $r['ok'] === true);
$row = $pdo->query("SELECT password_hash, attivo, telefono, email FROM utenti WHERE id=$testMedicoId")->fetch();
check('stato, password e contatti aggiornati a DB', $row && (int)$row['attivo'] === 0 && password_verify('nuovapw1', $row['password_hash']) && $row['telefono'] === '081 5559999' && $row['email'] === 'nuova@studio.it');
$r = call('api/tabelle.php', 'GET', ['action' => 'medici'], user: $segreteria);
check('medico disattivato nascosto dalle tendine', !in_array($testMedicoId, array_map(fn($x) => (int)$x['id'], $r['medici'])));
$r = call('api/studi.php', 'POST', ['action' => 'medico_update'], post: ['id' => $testMedicoId, 'attivo' => 1], user: $segreteria);
check('riattivazione medico', $r['ok'] === true);

/* ---------- 12. Studio: fasce orarie stanze ---------- */
$wd = (int)date('N', strtotime($testDate)); // giorno della settimana della data di test
$r = call('api/studi.php', 'GET', ['action' => 'fasce'], user: $segreteria);
check('lettura fasce', $r['ok'] === true);
$specDerm = (int)$bianchi['specialita_id'];
$createdFasce = [];
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 2, 'giorno_settimana' => $wd, 'ora_inizio' => '08:00', 'ora_fine' => '12:00', 'specialita_id' => $rossi['specialita_id']], user: $segreteria);
check('fascia stanza 2 8-12 Neurologia creata', $r['ok'] === true && $r['id'] > 0, $r['error'] ?? '');
$createdFasce[] = (int)$r['id'];
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 2, 'giorno_settimana' => $wd, 'ora_inizio' => '12:00', 'ora_fine' => '18:00', 'specialita_id' => $specDerm], user: $segreteria);
check("fascia stanza 2 12-18 {$bianchi['specialita']} creata", $r['ok'] === true);
$createdFasce[] = (int)$r['id'];
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 2, 'giorno_settimana' => $wd, 'ora_inizio' => '18:00', 'ora_fine' => '09:00', 'specialita_id' => $specDerm], user: $segreteria);
check('fascia con orario invertito rifiutata', $r['ok'] === false);
// controllo sovrapposizioni: specialità diverse sulla stessa fascia → BLOCCATE
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 2, 'giorno_settimana' => $wd, 'ora_inizio' => '10:00', 'ora_fine' => '11:00', 'specialita_id' => $specDerm, 'medico_id' => $bianchi['id']], user: $segreteria);
check('fascia sovrapposta con specialità diversa BLOCCATA', $r['ok'] === false && str_contains($r['error'] ?? '', 'Conflitto'), $r['error'] ?? '');
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 2, 'giorno_settimana' => $wd, 'ora_inizio' => '09:00', 'ora_fine' => '10:30', 'specialita_id' => $specDerm], user: $segreteria);
check('fascia sovrapposta (parzialmente) con specialità diversa BLOCCATA', $r['ok'] === false);
// stessa specialità sovrapposta ma fascia diversa → BLOCCATA (una fascia = un solo specialista)
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 2, 'giorno_settimana' => $wd, 'ora_inizio' => '10:00', 'ora_fine' => '11:00', 'specialita_id' => $rossi['specialita_id']], user: $segreteria);
check('fascia sovrapposta stessa specialità (fascia diversa) BLOCCATA', $r['ok'] === false && str_contains($r['error'] ?? '', 'Conflitto'), $r['error'] ?? '');
// duplicato esatto → segnalato come già esistente
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 2, 'giorno_settimana' => $wd, 'ora_inizio' => '08:00', 'ora_fine' => '12:00', 'specialita_id' => $rossi['specialita_id']], user: $segreteria);
check('fascia duplicata identica segnalata come già esistente', $r['ok'] === false && str_contains($r['error'] ?? '', 'già esistente'), $r['error'] ?? '');
// medico diverso, stessa specialità, stesso orario → BLOCCATA
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 2, 'giorno_settimana' => $wd, 'ora_inizio' => '08:00', 'ora_fine' => '12:00', 'specialita_id' => $rossi['specialita_id'], 'medico_id' => $bianchi['id']], user: $segreteria);
check('stessa specialità con medico diverso sovrapposto BLOCCATO', $r['ok'] === false);
// fascia generica (qualsiasi specialità) sovrapposta a specifica → BLOCCATA (ambiguità di possesso)
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 2, 'giorno_settimana' => $wd, 'ora_inizio' => '08:00', 'ora_fine' => '09:00'], user: $segreteria);
check('fascia generica sovrapposta a specialità specifica BLOCCATA', $r['ok'] === false);
// fascia adiacente (non sovrapposta) → consentita
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 2, 'giorno_settimana' => $wd, 'ora_inizio' => '18:00', 'ora_fine' => '20:00', 'specialita_id' => $specDerm], user: $segreteria);
check('fascia adiacente altra specialità CONSENTITA', $r['ok'] === true, $r['error'] ?? '');
$createdFasce[] = (int)$r['id'];
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 2, 'giorno_settimana' => $wd, 'ora_inizio' => '08:00', 'ora_fine' => '12:00', 'specialita_id' => $rossi['specialita_id']], user: $rossi);
check('creazione fascia NEGATA al medico', $r['ok'] === false);

// Prenotazioni vs fasce
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 2, 'data' => $testDate, 'ora' => '10:00', 'durata_min' => 30], user: $segreteria);
check('prenotazione nella fascia della sua specialità CONSENTITA', $r['ok'] === true, $r['error'] ?? '');
$appFascia = (int)($r['id'] ?? 0); $createdApps[] = $appFascia;
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 2, 'data' => $testDate, 'ora' => '14:00', 'durata_min' => 30], user: $segreteria);
check('prenotazione fuori fascia (altra specialità) BLOCCATA', $r['ok'] === false && str_contains($r['error'] ?? '', 'fascia'), $r['error'] ?? '');
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 2, 'data' => $testDate, 'ora' => '11:30', 'durata_min' => 60], user: $segreteria);
check('prenotazione a cavallo di due fasce BLOCCATA', $r['ok'] === false);
// fascia stanza 3 vincolata al singolo medico
$r = call('api/studi.php', 'POST', ['action' => 'fascia_create'], post: ['stanza' => 3, 'giorno_settimana' => $wd, 'ora_inizio' => '08:00', 'ora_fine' => '20:00', 'specialita_id' => $rossi['specialita_id'], 'medico_id' => $rossi['id']], user: $segreteria);
check("fascia stanza 3 vincolata a {$rossi['username']} creata", $r['ok'] === true);
$createdFasce[] = (int)$r['id'];
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 3, 'data' => $testDate, 'ora' => '16:00', 'durata_min' => 30], user: $segreteria);
check('il medico della fascia prenota in stanza 3', $r['ok'] === true, $r['error'] ?? '');
$createdApps[] = (int)($r['id'] ?? 0);
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $testMedicoId, 'stanza' => 3, 'data' => $testDate, 'ora' => '17:00', 'durata_min' => 30], user: $segreteria);
check('altro medico (stessa specialità) BLOCCATO dalla fascia vincolata', $r['ok'] === false, $r['error'] ?? '');

/* ---------- 13. Ricerca disponibilità ---------- */
$r = call('api/appuntamenti.php', 'GET', ['action' => 'disponibilita', 'from' => $testDate, 'giorni' => 1, 'durata_min' => 30, 'specialita_id' => $rossi['specialita_id']], user: $segreteria);
$slotsOggi = $r['giorni'][0]['slots'] ?? [];
$chiavi = array_map(fn($s) => $s['ora'] . '-' . $s['stanza'], $slotsOggi);
check("disponibilità: slot 09:00 stanza 2 proposto per {$rossi['specialita']}", in_array('09:00-2', $chiavi, true), json_encode($chiavi));
check("disponibilità: slot 14:00 (fascia {$bianchi['specialita']}) NON proposto per {$rossi['specialita']}", !in_array('14:00-2', $chiavi, true), json_encode($chiavi));
check('disponibilità: slot occupato da appuntamento esistente assente', !in_array('11:00-2', $chiavi, true) && !in_array('10:00-3', $chiavi, true), json_encode($chiavi));
$r = call('api/appuntamenti.php', 'GET', ['action' => 'disponibilita', 'from' => $testDate, 'giorni' => 1, 'durata_min' => 30, 'specialita_id' => $specDerm], user: $segreteria);
$chiaviDerm = array_map(fn($s) => $s['ora'] . '-' . $s['stanza'], $r['giorni'][0]['slots'] ?? []);
check("disponibilità {$bianchi['specialita']}: 14:00 stanza 2 proposto", in_array('14:00-2', $chiaviDerm, true), json_encode($chiaviDerm));
check("disponibilità {$bianchi['specialita']}: mattina stanza 2 NON proposto (fascia {$rossi['specialita']})", !in_array('09:00-2', $chiaviDerm, true), json_encode($chiaviDerm));
$r = call('api/appuntamenti.php', 'GET', ['action' => 'disponibilita', 'from' => $testDate, 'giorni' => 1, 'durata_min' => 30, 'medico_id' => $rossi['id']], user: $segreteria);
$slotsRossi = $r['giorni'][0]['slots'] ?? [];
check("disponibilità filtrata per medico: tutti gli slot sono di {$rossi['username']}", $slotsRossi && count(array_unique(array_column($slotsRossi, 'medico_id'))) === 1);
$chiaviRossi = array_map(fn($s) => $s['ora'] . '-' . $s['stanza'], $slotsRossi);
check('disponibilità medico: slot 17:00 stanza 3 (sua fascia) libero', in_array('17:00-3', $chiaviRossi, true), json_encode($chiaviRossi));
check('disponibilità medico: 16:00 stanza 3 occupato da lui stesso, escluso', !in_array('16:00-3', $chiaviRossi, true), json_encode($chiaviRossi));

/* ---------- 14. Stato "da confermare" e spostamento appuntamenti ---------- */
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 1, 'data' => $testDate, 'ora' => '09:00', 'durata_min' => 30, 'stato' => 'da_confermare', 'importo' => 70], user: $segreteria);
check('creazione appuntamento "da confermare"', $r['ok'] === true && $r['id'] > 0, $r['error'] ?? '');
$appDaConf = (int)($r['id'] ?? 0); $createdApps[] = $appDaConf;
$row = $pdo->query("SELECT stato FROM appuntamenti WHERE id=$appDaConf")->fetch();
check('stato da_confermare a DB', $row && $row['stato'] === 'da_confermare');
// conferma da parte del paziente
$r = call('api/appuntamenti.php', 'POST', ['action' => 'update'], post: ['id' => $appDaConf, 'paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 1, 'data' => $testDate, 'ora' => '09:00', 'durata_min' => 30, 'stato' => 'confermato', 'importo' => 70], user: $segreteria);
check('paziente conferma → stato confermato', $r['ok'] === true);
// pagamento parziale sulla visita
$r = call('api/appuntamenti.php', 'POST', ['action' => 'pay'], post: ['id' => $appDaConf, 'importo' => 30], user: $segreteria);
check('acconto 30 € registrato prima dello spostamento', $r['ok'] === true && (float)$r['appuntamento']['pagato'] === 30.0, $r['error'] ?? '');
// spostamento: slot occupato → bloccato
$r = call('api/appuntamenti.php', 'POST', ['action' => 'sposta'], post: ['id' => $appDaConf, 'data' => $testDate, 'ora' => '11:00', 'stanza' => 2], user: $segreteria);
check('spostamento su slot occupato BLOCCATO', $r['ok'] === false);
// spostamento valido
$r = call('api/appuntamenti.php', 'POST', ['action' => 'sposta'], post: ['id' => $appDaConf, 'data' => $testDate, 'ora' => '17:00', 'stanza' => 1], user: $segreteria);
check('spostamento su slot libero CONSENTITO', $r['ok'] === true && $r['id'] > 0, $r['error'] ?? '');
$appNuovo = (int)($r['id'] ?? 0); $createdApps[] = $appNuovo;
$old = $pdo->query("SELECT stato, rimandato_a FROM appuntamenti WHERE id=$appDaConf")->fetch();
$new = $pdo->query("SELECT stato, data, ora, importo, pagato, paziente_id, medico_id FROM appuntamenti WHERE id=$appNuovo")->fetch();
check('vecchio appuntamento marcato "spostato" con rimando', $old && $old['stato'] === 'spostato' && str_contains((string)$old['rimandato_a'], '17:00'), json_encode($old));
check('nuovo appuntamento conserva stato, importo e soggetti', $new && $new['stato'] === 'confermato' && (float)$new['importo'] === 70.0 && (float)$new['pagato'] === 30.0 && (int)$new['paziente_id'] === $testPz && (int)$new['medico_id'] === (int)$rossi['id']);
$pg = $pdo->query("SELECT COUNT(*) c FROM pagamenti WHERE appuntamento_id=$appNuovo")->fetch()['c'];
check('i pagamenti hanno seguito la visita spostata', (int)$pg === 1);
$slotLibero = null;
$r = call('api/appuntamenti.php', 'GET', ['action' => 'disponibilita', 'from' => $testDate, 'giorni' => 1, 'durata_min' => 30, 'medico_id' => $rossi['id']], user: $segreteria);
foreach ($r['giorni'][0]['slots'] ?? [] as $s) if ($s['ora'] === '09:00' && $s['stanza'] === 1) $slotLibero = $s;
check('dopo lo spostamento il vecchio slot torna disponibile', $slotLibero !== null);
$r = call('api/appuntamenti.php', 'POST', ['action' => 'sposta'], post: ['id' => $appDaConf, 'data' => $testDate, 'ora' => '18:00', 'stanza' => 1], user: $rossi);
check('spostamento di appuntamento altrui NEGATO al medico', $r['ok'] === false);
// avviso live: slot libero / occupato / fascia incompatibile
$r = call('api/appuntamenti.php', 'GET', ['action' => 'check_slot', 'data' => $testDate, 'ora' => '18:00', 'durata_min' => 30, 'stanza' => 1, 'medico_id' => $rossi['id']], user: $segreteria);
check('check_slot: slot libero rilevato', $r['ok'] === true && $r['stato'] === 'libero', json_encode($r));
$r = call('api/appuntamenti.php', 'GET', ['action' => 'check_slot', 'data' => $testDate, 'ora' => '11:00', 'durata_min' => 30, 'stanza' => 2, 'medico_id' => $rossi['id']], user: $segreteria);
check('check_slot: slot occupato segnalato', $r['ok'] === true && $r['stato'] === 'occupata', json_encode($r));
$r = call('api/appuntamenti.php', 'GET', ['action' => 'check_slot', 'data' => $testDate, 'ora' => '14:00', 'durata_min' => 30, 'stanza' => 2, 'medico_id' => $rossi['id']], user: $segreteria);
check('check_slot: fascia non compatibile segnalata', $r['ok'] === true && $r['stato'] === 'bloccato' && str_contains($r['messaggio'] ?? '', 'fascia'), json_encode($r));
$r = call('api/appuntamenti.php', 'GET', ['action' => 'check_slot', 'data' => $testDate, 'ora' => '18:00', 'durata_min' => 30, 'stanza' => 1, 'medico_id' => $rossi['id']], user: $rossi);
check('check_slot: leggibile anche dai medici', $r['ok'] === true && $r['stato'] === 'libero');
$r = call('api/appuntamenti.php', 'GET', ['action' => 'list', 'from' => $testDate, 'to' => $testDate], user: $segreteria);
check('calendario non mostra più l\'appuntamento spostato', count(array_filter($r['appuntamenti'], fn($x) => (int)$x['id'] === $appDaConf)) === 0);

/* ---------- 15. Indisponibilità medico e riprogrammazione di massa ---------- */
$unavDa = $unavGiorno;
$unavA  = date('Y-m-d', strtotime($unavGiorno . ' +1 day'));
// appuntamenti del medico nel periodo di assenza
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 1, 'data' => $unavGiorno, 'ora' => '09:00', 'durata_min' => 30], user: $segreteria);
check('appuntamento A nel periodo assenza creato (prima della segnalazione)', $r['ok'] === true, $r['error'] ?? '');
$appA = (int)($r['id'] ?? 0); $createdApps[] = $appA;
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 2, 'data' => $unavGiorno, 'ora' => '10:00', 'durata_min' => 30], user: $segreteria);
$appB = (int)($r['id'] ?? 0); $createdApps[] = $appB;
$r = call('api/indisponibilita.php', 'POST', ['action' => 'create'], post: ['medico_id' => $rossi['id'], 'data_inizio' => $unavDa, 'data_fine' => $unavA, 'motivo' => 'ferie'], user: $segreteria);
check('indisponibilità registrata dalla segreteria', $r['ok'] === true && $r['id'] > 0, $r['error'] ?? '');
$unavId = (int)($r['id'] ?? 0);
check('indisponibilità conta gli appuntamenti da riprogrammare', (int)($r['indisponibilita']['n_da_riprogrammare'] ?? 0) === 2, json_encode($r['indisponibilita'] ?? []));
$r = call('api/appuntamenti.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'medico_id' => $rossi['id'], 'stanza' => 1, 'data' => $unavGiorno, 'ora' => '11:00', 'durata_min' => 30], user: $segreteria);
check('nuova prenotazione nel periodo di assenza BLOCCATA', $r['ok'] === false && str_contains($r['error'], 'indisponibilità'), $r['error'] ?? '');
$r = call('api/appuntamenti.php', 'GET', ['action' => 'check_slot', 'data' => $unavDa, 'ora' => '09:00', 'durata_min' => 30, 'stanza' => 1, 'medico_id' => $rossi['id']], user: $segreteria);
check('check_slot: indisponibilità medico segnalata', $r['ok'] === true && $r['stato'] === 'bloccato' && str_contains($r['messaggio'] ?? '', 'indisponibilità'), json_encode($r));
$r = call('api/appuntamenti.php', 'GET', ['action' => 'disponibilita', 'from' => $unavDa, 'giorni' => 2, 'durata_min' => 30, 'medico_id' => $rossi['id']], user: $segreteria);
$nSlotsRossi = array_sum(array_map(fn($g) => count($g['slots']), $r['giorni'] ?? []));
check('disponibilità: nessuno slot per il medico assente', $r['ok'] === true && $nSlotsRossi === 0, "n=$nSlotsRossi");
$r = call('api/appuntamenti.php', 'GET', ['action' => 'disponibilita', 'from' => $unavDa, 'giorni' => 2, 'durata_min' => 30, 'specialita_id' => $specDerm], user: $segreteria);
check('disponibilità: gli altri medici restano prenotabili', $r['ok'] === true && array_sum(array_map(fn($g) => count($g['slots']), $r['giorni'])) > 0);
$r = call('api/indisponibilita.php', 'POST', ['action' => 'create'], post: ['medico_id' => $bianchi['id'], 'data_inizio' => $unavDa, 'data_fine' => $unavA], user: $rossi);
check('medico NON può dichiarare l\'assenza di un collega', $r['ok'] === false);
$r = call('api/indisponibilita.php', 'POST', ['action' => 'create'], post: ['medico_id' => $rossi['id'], 'data_inizio' => date('Y-m-d', strtotime($testDate . ' +10 days')), 'data_fine' => date('Y-m-d', strtotime($testDate . ' +11 days')), 'motivo' => 'formazione'], user: $rossi);
check('medico dichiara la PROPRIA assenza', $r['ok'] === true);
$unavId2 = (int)($r['id'] ?? 0);
$r = call('api/indisponibilita.php', 'GET', ['action' => 'toccati', 'id' => $unavId], user: $segreteria);
check('elenco toccati: A e B per il medico assente', count($r['toccati'] ?? []) === 2);
// param escludi: gli slot dell'onda di riprogrammazioni contano come liberati
// (spostando app2 e l'appuntamento in fascia delle 10:00, il medico si libera e la stanza 3 alle 10:00 torna disponibile)
$r = call('api/appuntamenti.php', 'GET', ['action' => 'disponibilita', 'from' => $testDate, 'giorni' => 1, 'durata_min' => 30, 'medico_id' => $rossi['id'], 'escludi' => "$app2,$appFascia"], user: $segreteria);
$chiaviEscl = array_map(fn($s) => $s['ora'] . '-' . $s['stanza'], $r['giorni'][0]['slots'] ?? []);
check('escludi: slot 10:00 stanza 3 offerto per l\'onda di spostamenti', in_array('10:00-3', $chiaviEscl, true), json_encode($chiaviEscl));
// senza escludi non deve invece comparire
$r = call('api/appuntamenti.php', 'GET', ['action' => 'disponibilita', 'from' => $testDate, 'giorni' => 1, 'durata_min' => 30, 'medico_id' => $rossi['id']], user: $segreteria);
$chiaviNoEscl = array_map(fn($s) => $s['ora'] . '-' . $s['stanza'], $r['giorni'][0]['slots'] ?? []);
check('senza escludi il slot 10:00 stanza 3 resta occupato', !in_array('10:00-3', $chiaviNoEscl, true));
// spostamento del paziente A fuori dal periodo di assenza
$r = call('api/appuntamenti.php', 'POST', ['action' => 'sposta'], post: ['id' => $appA, 'data' => $testDate, 'ora' => '09:00', 'stanza' => 1], user: $segreteria);
check('riprogrammazione paziente A su data fuori assenza', $r['ok'] === true, $r['error'] ?? '');
$createdApps[] = (int)($r['id'] ?? 0);
$r = call('api/indisponibilita.php', 'GET', ['action' => 'toccati', 'id' => $unavId], user: $segreteria);
check('contatore toccati aggiornato dopo lo spostamento (1 residuo)', count($r['toccati'] ?? []) === 1 && (int)($r['toccati'][0]['id'] ?? 0) === $appB);
// cleanup indisponibilità
$pdo->exec("DELETE FROM indisponibilita WHERE id IN ($unavId, $unavId2)");

/* ---------- 16. Contabilità: elenco prescrizioni e giornale incassi ---------- */
$r = call('api/ricette.php', 'GET', ['action' => 'elenco'], user: $segreteria);
$diTest = array_filter($r['ricette'] ?? [], fn($x) => str_contains($x['diagnosi'] ?? '', 'cefalea') || str_contains($x['diagnosi'] ?? '', 'lombalgia'));
check('elenco prescrizioni: elettronica e cartacea presenti', $r['ok'] === true && count($diTest) >= 2, json_encode(array_column($r['ricette'] ?? [], 'tipo')));
$r = call('api/ricette.php', 'GET', ['action' => 'elenco', 'tipo' => 'cartacea'], user: $segreteria);
check('filtro tipo cartacea', $r['ok'] === true && count(array_unique(array_column($r['ricette'], 'tipo'))) <= 1);
$r = call('api/ricette.php', 'GET', ['action' => 'elenco', 'specialita_id' => $rossi['specialita_id']], user: $segreteria);
check('filtro specialità', $r['ok'] === true && count(array_unique(array_column($r['ricette'], 'specialita'))) === 1);
$r = call('api/ricette.php', 'GET', ['action' => 'elenco'], user: $rossi);
check('elenco: medico vede solo la sua specialità', $r['ok'] === true && count(array_unique(array_column($r['ricette'], 'specialita'))) <= 1);
$oggiReale = date('Y-m-d');
$r = call('api/report.php', 'GET', ['action' => 'ultimi_pagamenti', 'da' => $oggiReale, 'a' => $oggiReale], user: $segreteria);
check('giornale incassi con filtri: righe e totale coerenti', $r['ok'] === true && count($r['pagamenti']) >= 2 && abs((float)$r['totale'] - array_sum(array_map(fn($x) => (float)$x['importo'], $r['pagamenti']))) < 0.01, json_encode($r['totale'] ?? null));
$r = call('api/report.php', 'GET', ['action' => 'ultimi_pagamenti', 'da' => '2099-12-31'], user: $segreteria);
check('giornale incassi: periodo futuro vuoto', $r['ok'] === true && count($r['pagamenti']) === 0 && (float)$r['totale'] === 0.0, json_encode($r));

/* ---------- 17. Moduli prescrizione preformati (medici) ---------- */
$farmaciMod = [['prodotto' => 'Tachipirina', 'dosaggio' => '1000 mg', 'quantita' => '1 confezione', 'istruzioni' => '1 cp 2 volte al dì']];
$r = call('api/moduli.php', 'POST', ['action' => 'create'], post: ['nome' => 'Visita cefalea', 'luogo' => 'Napoli', 'diagnosi' => 'cefalea tensiva', 'esami' => 'emocromo, TC encefalo', 'farmaci' => $farmaciMod], user: $rossi);
check('creazione modulo preformato', $r['ok'] === true && $r['id'] > 0, $r['error'] ?? '');
$modId = (int)($r['id'] ?? 0);
$row = $pdo->query("SELECT luogo, diagnosi, esami FROM moduli WHERE id=$modId")->fetch();
check('modulo a DB con tutte le sezioni', $row && $row['luogo'] === 'Napoli' && str_contains($row['diagnosi'], 'cefalea') && str_contains($row['esami'], 'emocromo'));
$n = $pdo->query("SELECT COUNT(*) c FROM moduli_farmaci WHERE modulo_id=$modId")->fetch()['c'];
check('farmaci del modulo salvati', (int)$n === 1);
$r = call('api/moduli.php', 'GET', ['action' => 'get', 'id' => $modId], user: $rossi);
check('lettura modulo con farmaci', $r['ok'] === true && count($r['modulo']['farmaci']) === 1);
$r = call('api/moduli.php', 'GET', ['action' => 'get', 'id' => $modId], user: $bianchi);
check('modulo di altro medico NON accessibile', $r['ok'] === false);
$r = call('api/moduli.php', 'POST', ['action' => 'update'], post: ['id' => $modId, 'nome' => 'Visita cefalea v2', 'luogo' => 'Napoli', 'diagnosi' => 'cefalea tensiva ricorrente', 'esami' => 'emocromo', 'farmaci' => [['prodotto' => 'Oki', 'dosaggio' => '', 'quantita' => '', 'istruzioni' => 'se dolore']]], user: $rossi);
check('aggiornamento modulo (nome, diagnosi, farmaci sostituiti)', $r['ok'] === true);
$n = $pdo->query("SELECT COUNT(*) c FROM moduli_farmaci WHERE modulo_id=$modId")->fetch()['c'];
check('farmaci aggiornati a DB', (int)$n === 1);
$r = call('api/moduli.php', 'POST', ['action' => 'create'], post: ['nome' => 'X', 'farmaci' => []], user: $bianchi);
check('modulo creato da altro medico è privato (lista di rossi non lo vede)', $r['ok'] === true);
$modAltro = (int)($r['id'] ?? 0);
$r = call('api/moduli.php', 'GET', ['action' => 'list'], user: $rossi);
check('lista moduli personale', !in_array($modAltro, array_map(fn($x) => (int)$x['id'], $r['moduli'] ?? [])) && in_array($modId, array_map(fn($x) => (int)$x['id'], $r['moduli'])));
$r = call('api/moduli.php', 'POST', ['action' => 'delete'], post: ['id' => $modAltro], user: $bianchi);
check('eliminazione modulo', $r['ok'] === true);
// ricetta elettronica con luogo ed esami (sezioni del modulo)
$r = call('api/ricette.php', 'POST', ['action' => 'create'], post: ['paziente_id' => $testPz, 'diagnosi' => 'cefalea tensiva', 'luogo' => 'Napoli', 'esami' => 'emocromo completo', 'farmaci' => $farmaciMod], user: $rossi);
check('ricetta elettronica con luogo ed esami', $r['ok'] === true && $r['id'] > 0);
$rxLuogo = (int)($r['id'] ?? 0); $createdApps[] = 0; // (nessun appuntamento)
$row = $pdo->query("SELECT luogo, esami FROM ricette WHERE id=$rxLuogo")->fetch();
check('luogo ed esami a DB sulla ricetta', $row && $row['luogo'] === 'Napoli' && str_contains($row['esami'], 'emocromo'));
$pdo->exec("DELETE FROM ricette WHERE id=$rxLuogo");
$pdo->exec("DELETE FROM moduli WHERE id=$modId");

$r = call('api/appuntamenti.php', 'POST', ['action' => 'delete'], post: ['id' => $app1], user: $segreteria);
check('cancellazione appuntamento pagato → stato annullato', $r['ok'] === true && $r['annullato'] === true);
$row = $pdo->query("SELECT stato FROM appuntamenti WHERE id=$app1")->fetch();
$payments = $pdo->query("SELECT COUNT(*) c FROM pagamenti WHERE appuntamento_id=$app1")->fetch()['c'];
check('cancellazione pagata conserva la visita e i pagamenti', $row && $row['stato'] === 'annullato' && (int)$payments >= 1);

/* ---------- pulizia dati di test ---------- */
$inApps = implode(',', array_merge($createdApps, [$app1, $app2, $app3, $app4])) ?: '0';
$inFasce = implode(',', $createdFasce) ?: '0';
// pulizia allargata: anche residui 'Della Prova' di esecuzioni interrotte
$pdo->exec("DELETE rf FROM ricette_farmaci rf JOIN ricette r ON r.id=rf.ricetta_id JOIN pazienti p ON p.id=r.paziente_id WHERE p.cognome = 'Della Prova'");
$pdo->exec("DELETE r FROM ricette r JOIN pazienti p ON p.id=r.paziente_id WHERE p.cognome = 'Della Prova'");
$pdo->exec("DELETE pg FROM pagamenti pg JOIN appuntamenti a ON a.id=pg.appuntamento_id JOIN pazienti p ON p.id=a.paziente_id WHERE p.cognome = 'Della Prova'");
$pdo->exec("DELETE a FROM appuntamenti a JOIN pazienti p ON p.id=a.paziente_id WHERE p.cognome = 'Della Prova'");
$pdo->exec("DELETE FROM pazienti WHERE cognome = 'Della Prova'");
$pdo->exec("DELETE rf FROM ricette_farmaci rf JOIN ricette r ON r.id=rf.ricetta_id WHERE r.paziente_id=$testPz");
$pdo->exec("DELETE FROM ricette WHERE paziente_id=$testPz");
$pdo->exec("DELETE p FROM pagamenti p JOIN appuntamenti a ON a.id=p.appuntamento_id WHERE a.paziente_id=$testPz OR a.id IN ($inApps)");
$pdo->exec("DELETE FROM appuntamenti WHERE paziente_id=$testPz OR id IN ($inApps)");
$pdo->exec("DELETE FROM stanze_fasce WHERE id IN ($inFasce)");
if ($testMedicoId) $pdo->exec("DELETE FROM utenti WHERE id=$testMedicoId");
$pdo->exec("DELETE FROM utenti WHERE username IN ('dr.prova.tmp', 'dr.prova2.tmp', 'dr.prova3.tmp')");
$pdo->exec("DELETE FROM pazienti WHERE id=$testPz");
if (isset($testAccordoId) && $testAccordoId) $pdo->exec("DELETE FROM accordi_medici WHERE id=" . (int)$testAccordoId);
if (isset($testCostoStudioId) && $testCostoStudioId) $pdo->exec("DELETE FROM costi_studio WHERE id=" . (int)$testCostoStudioId);
$pdo->exec("DELETE FROM costi_gestione_medici WHERE medico_id=" . (int)$rossi['id']);
$uploads = $GLOBALS['config']['app']['uploads_dir'];
foreach (glob($uploads . "/ricetta_{$testPz}_*.pdf") as $f) @unlink($f);
@unlink($pdf); @unlink($bad);

echo "\n=========== RISULTATO: $pass passati, $fail falliti ===========\n";
exit($fail ? 1 : 0);

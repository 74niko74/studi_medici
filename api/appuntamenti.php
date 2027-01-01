<?php
/** Gestione appuntamenti (calendario, 3 stanze) e pagamenti delle visite */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$u = require_login();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

const STANZE_MAX = 3;

/** Conflitto di sala: stesso giorno e orari sovrapposti sulla stessa stanza */
function overlap_conflict(PDO $pdo, string $data, string $ora, int $durata, int $stanza, int $exclude = 0): bool {
    $st = $pdo->prepare(
        'SELECT COUNT(*) c FROM appuntamenti
         WHERE data = ? AND stanza = ? AND stato NOT IN ("annullato", "spostato") AND id <> ?
           AND ora < ADDTIME(?, SEC_TO_TIME(? * 60))
           AND ADDTIME(ora, SEC_TO_TIME(durata_min * 60)) > ?');
    $st->execute([$data, $stanza, $exclude, $ora, $durata, $ora]);
    return (bool)$st->fetch()['c'];
}

function prenotazione_lock(PDO $pdo, string $data, int $stanza): bool {
    $st = $pdo->prepare('SELECT GET_LOCK(?, 5) AS acquired');
    $st->execute(["studi_medici_appuntamento:$data:$stanza"]);
    return (int)$st->fetch()['acquired'] === 1;
}

function prenotazione_unlock(PDO $pdo, string $data, int $stanza): void {
    $st = $pdo->prepare('SELECT RELEASE_LOCK(?)');
    $st->execute(["studi_medici_appuntamento:$data:$stanza"]);
}

function aggiorna_pagato(PDO $pdo, int $aid): void {
    $pdo->prepare('UPDATE appuntamenti a SET a.pagato = COALESCE((SELECT SUM(p.importo) FROM pagamenti p WHERE p.appuntamento_id = a.id), 0) WHERE a.id = ?')
        ->execute([$aid]);
}

/** Fascia oraria: se per la stanza/giorno esistono fasce configurate, l'appuntamento
 *  deve rientrarne in una compatibile con la specialità (ed eventualmente il medico) del medico assegnato.
 *  Inoltre il medico non può essere prenotato in un periodo di indisponibilità comunicata. */
function fascia_conflitto(PDO $pdo, string $data, string $ora, int $durata, int $stanza, int $medico_id): ?string {
    $st = $pdo->prepare('SELECT COUNT(*) c FROM indisponibilita WHERE medico_id = ? AND ? BETWEEN data_inizio AND data_fine');
    $st->execute([$medico_id, $data]);
    if ((int)$st->fetch()['c']) {
        return 'Il medico non è disponibile in quella data (indisponibilità comunicata). Scegli un\'altra data.';
    }
    $giorno = (int)date('N', strtotime($data)); // 1=lunedì ... 7=domenica
    $fine = date('H:i', strtotime($ora) + $durata * 60);
    $spec = $pdo->prepare('SELECT specialita_id FROM utenti WHERE id = ?');
    $spec->execute([$medico_id]);
    $specialita_id = (int)($spec->fetch()['specialita_id'] ?? 0);
    $st = $pdo->prepare('SELECT COUNT(*) c FROM stanze_fasce WHERE stanza = ? AND giorno_settimana = ?');
    $st->execute([$stanza, $giorno]);
    if (!(int)$st->fetch()['c']) return null; // nessuna programmazione per la stanza quel giorno: libero
    $st = $pdo->prepare(
        'SELECT COUNT(*) c FROM stanze_fasce
         WHERE stanza = ? AND giorno_settimana = ? AND ora_inizio <= ? AND ora_fine >= ?
           AND (specialita_id IS NULL OR specialita_id = ?)
           AND (medico_id IS NULL OR medico_id = ?)');
    $st->execute([$stanza, $giorno, $ora, $fine, $specialita_id, $medico_id]);
    if ((int)$st->fetch()['c']) return null;
    return 'La stanza ' . $stanza . ' in quel giorno/orario è assegnata ad altre specialità (fascia oraria). Verifica la programmazione dello studio.';
}

function riga_appuntamento($id) {
    $st = db()->prepare(
        'SELECT a.*, p.nome AS paz_nome, p.cognome AS paz_cognome, p.telefono AS paz_telefono,
                m.nome_completo AS medico, sp.nome AS specialita
         FROM appuntamenti a
         LEFT JOIN pazienti p ON p.id = a.paziente_id
         JOIN utenti m ON m.id = a.medico_id
         JOIN specialita sp ON sp.id = m.specialita_id
         WHERE a.id = ?');
    $st->execute([$id]);
    return $st->fetch();
}

if ($method === 'GET' && $action === 'list') {
    $from = valid_date($_GET['from'] ?? null) ?: date('Y-m-d');
    $to = valid_date($_GET['to'] ?? null) ?: $from;
    $medico = $_GET['medico_id'] ?? '';
    $sql = "SELECT a.*, p.nome AS paz_nome, p.cognome AS paz_cognome, p.telefono AS paz_telefono,
                   m.nome_completo AS medico, sp.nome AS specialita
            FROM appuntamenti a
            LEFT JOIN pazienti p ON p.id = a.paziente_id
            JOIN utenti m ON m.id = a.medico_id
            JOIN specialita sp ON sp.id = m.specialita_id
            WHERE a.data BETWEEN ? AND ? AND a.stato <> 'spostato'";
    $par = [$from, $to];
    if ($u['ruolo'] === 'medico') {
        // il medico vede SOLO i propri appuntamenti, qualunque filtro scelga
        $medico = $u['id'];
    }
    if ($medico !== '' && $medico !== null) { $sql .= ' AND a.medico_id = ?'; $par[] = (int)$medico; }
    $sql .= ' ORDER BY a.data, a.ora';
    $st = $pdo->prepare($sql); $st->execute($par);
    ok(['appuntamenti' => $st->fetchAll()]);
}

if ($method === 'GET' && ($action === 'get' || $action === 'pagamenti')) {
    $id = (int)($_GET['id'] ?? 0);
    $a = riga_appuntamento($id);
    if (!$a) fail('Appuntamento non trovato', 404);
    if ($u['ruolo'] === 'medico') {
        if ((int)$a['medico_id'] !== (int)$u['id']) fail('Accesso consentito solo ai propri appuntamenti', 403);
        if ($a['paziente_id']) assert_paziente_access($u, (int)$a['paziente_id']);
    }
    $st = $pdo->prepare('SELECT p.*, us.nome_completo AS inserito_da FROM pagamenti p LEFT JOIN utenti us ON us.id = p.created_by WHERE p.appuntamento_id = ? ORDER BY p.data');
    $st->execute([$id]);
    ok(['appuntamento' => $a, 'pagamenti' => $st->fetchAll()]);
}

if ($method === 'POST' && ($action === 'create' || $action === 'update')) {
    if ($u['ruolo'] === 'superadmin') fail('Il superamministratore non può modificare dati clinici o appuntamenti', 403);
    $b = input_post();
    $data = valid_date($b['data'] ?? null) ?: fail('Data non valida');
    $ora = valid_time($b['ora'] ?? null) ?: fail('Ora non valida');
    $durata = max(15, min(240, int_field($b, 'durata_min', 30)));
    $stanza = int_field($b, 'stanza', 1);
    if ($stanza < 1 || $stanza > STANZE_MAX) fail('Stanza non valida (1-' . STANZE_MAX . ')');
    $motivo = str_field($b, 'motivo');
    $stato = in_array($b['stato'] ?? '', ['da_confermare', 'confermato', 'completato', 'annullato'], true) ? $b['stato'] : 'confermato';

    // Paziente e medico
    $paz_id = int_field($b, 'paziente_id');
    if ($paz_id) assert_paziente_access($u, $paz_id);
    if ($u['ruolo'] === 'medico') {
        $medico_id = (int)$u['id'];
    } else {
        $medico_id = int_field($b, 'medico_id') ?: fail('Seleziona il medico');
        $st = $pdo->prepare('SELECT COUNT(*) c FROM utenti WHERE id=? AND ruolo="medico"');
        $st->execute([$medico_id]);
        if (!$st->fetch()['c']) fail('Medico non valido');
    }

    // Importo: solo segreteria
    $importo = null;
    if ($u['ruolo'] === 'segreteria') {
        $importo = max(0, (float)($b['importo'] ?? 0));
    }

    if (!prenotazione_lock($pdo, $data, $stanza)) {
        fail('Impossibile acquisire il blocco sulla stanza: riprovare', 409);
    }

    if ($action === 'create') {
        if ($u['ruolo'] === 'segreteria' && !$paz_id) fail('Seleziona il paziente');
        if ($e = fascia_conflitto($pdo, $data, $ora, $durata, $stanza, $medico_id)) fail($e, 409);
        if (overlap_conflict($pdo, $data, $ora, $durata, $stanza)) {
            fail('La stanza ' . $stanza . ' è già occupata in quell\'orario', 409);
        }
        $st = $pdo->prepare(
            'INSERT INTO appuntamenti (paziente_id, medico_id, stanza, data, ora, durata_min, motivo, stato, importo, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?)');
        $st->execute([$paz_id, $medico_id, $stanza, $data, $ora, $durata, $motivo, $stato, $importo ?: 0, $u['id']]);
        $newId = (int)$pdo->lastInsertId();
        prenotazione_unlock($pdo, $data, $stanza);
        audit_log('create', 'appuntamento', $newId, ['paziente_id' => $paz_id, 'medico_id' => $medico_id, 'data' => $data, 'ora' => $ora, 'stanza' => $stanza]);
        ok(['id' => $newId]);
    } else {
        $id = (int)($b['id'] ?? 0);
        $a = riga_appuntamento($id);
        if (!$a) fail('Appuntamento non trovato', 404);
        if ($u['ruolo'] === 'medico' && (int)$a['medico_id'] !== (int)$u['id']) fail('Puoi modificare solo i tuoi appuntamenti', 403);
        if ($e = fascia_conflitto($pdo, $data, $ora, $durata, $stanza, $medico_id)) fail($e, 409);
        if (overlap_conflict($pdo, $data, $ora, $durata, $stanza, $id)) {
            fail('La stanza ' . $stanza . ' è già occupata in quell\'orario', 409);
        }
        if ($importo === null) $importo = (float)$a['importo'];
        $st = $pdo->prepare(
            'UPDATE appuntamenti SET paziente_id=?, medico_id=?, stanza=?, data=?, ora=?, durata_min=?, motivo=?, stato=?, importo=? WHERE id=?');
        $st->execute([$paz_id, $medico_id, $stanza, $data, $ora, $durata, $motivo, $stato, $importo, $id]);
        prenotazione_unlock($pdo, $data, $stanza);
        audit_log('update', 'appuntamento', $id, ['paziente_id' => $paz_id, 'medico_id' => $medico_id, 'data' => $data, 'ora' => $ora, 'stanza' => $stanza]);
        ok(['id' => $id]);
    }
}

if ($method === 'POST' && $action === 'pay') {
    // Registrazione pagamento / incasso visita (segreteria o superamministratore)
    $u2 = require_contabile();
    $b = input_post();
    $id = (int)($b['id'] ?? 0);
    $importo = round((float)($b['importo'] ?? 0), 2);
    if ($importo <= 0) fail('Importo non valido');

    $data = valid_date($b['data'] ?? null);
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT id, importo, pagato FROM appuntamenti WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $a = $st->fetch();
        if (!$a) {
            $pdo->rollBack();
            fail('Appuntamento non trovato', 404);
        }
        $rimanente = round((float)$a['importo'] - (float)$a['pagato'], 2);
        if ($importo > $rimanente + 0.009) {
            $pdo->rollBack();
            fail("Importo maggiore del residuo da saldare (€ " . number_format($rimanente, 2, ',', '.') . ")");
        }

        $sql = 'INSERT INTO pagamenti (appuntamento_id, importo, created_by' . ($data ? ', data' : '') . ') VALUES (?,?,?' . ($data ? ',?' : '') . ')';
        $st = $pdo->prepare($sql);
        $st->execute($data ? [$id, $importo, $u2['id'], $data] : [$id, $importo, $u2['id']]);
        aggiorna_pagato($pdo, $id);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    audit_log('payment', 'pagamento', $id, ['appuntamento_id' => $id, 'importo' => $importo, 'data' => $data]);
    ok(['appuntamento' => riga_appuntamento($id)]);
}

if ($method === 'POST' && $action === 'delete') {
    if ($u['ruolo'] === 'superadmin') fail('Il superamministratore non può eliminare appuntamenti', 403);
    $id = (int)(input_post()['id'] ?? 0);
    $a = riga_appuntamento($id);
    if (!$a) fail('Appuntamento non trovato', 404);
    if ($u['ruolo'] === 'medico' && (int)$a['medico_id'] !== (int)$u['id']) fail('Puoi eliminare solo i tuoi appuntamenti', 403);

    $st = $pdo->prepare('SELECT COUNT(*) c FROM pagamenti WHERE appuntamento_id = ?');
    $st->execute([$id]);
    if ((int)$st->fetch()['c'] > 0) {
        $pdo->prepare("UPDATE appuntamenti SET stato = 'annullato' WHERE id = ?")->execute([$id]);
        audit_log('cancel', 'appuntamento', $id, ['stato_precedente' => $a['stato'] ?? null, 'motivo' => 'pagamenti_presenti']);
        ok(['annullato' => true]);
    }

    $st = $pdo->prepare('DELETE FROM appuntamenti WHERE id = ?');
    $st->execute([$id]);
    audit_log('delete', 'appuntamento', $id, ['stato' => $a['stato'] ?? null]);
    ok(['annullato' => false]);
}

if ($method === 'GET' && $action === 'check_slot') {
    // Verifica live di uno slot (per l'avviso nella finestra di prenotazione)
    $data = valid_date($_GET['data'] ?? null);
    $ora = valid_time($_GET['ora'] ?? null);
    $durata = max(15, min(240, (int)($_GET['durata_min'] ?? 30)));
    $stanza = (int)($_GET['stanza'] ?? 0);
    $medico_id = (int)($_GET['medico_id'] ?? 0);
    $id = (int)($_GET['id'] ?? 0);
    if (!$data || !$ora || $stanza < 1 || $stanza > STANZE_MAX || !$medico_id) {
        ok(['stato' => 'incompleto']);
    }
    $st = $pdo->prepare('SELECT COUNT(*) c FROM utenti WHERE id = ? AND ruolo = "medico"');
    $st->execute([$medico_id]);
    if (!$st->fetch()['c']) ok(['stato' => 'incompleto']);
    if ($e = fascia_conflitto($pdo, $data, $ora, $durata, $stanza, $medico_id)) {
        ok(['stato' => 'bloccato', 'messaggio' => $e]);
    }
    if (overlap_conflict($pdo, $data, $ora, $durata, $stanza, $id)) {
        ok(['stato' => 'occupata', 'messaggio' => 'La stanza ' . $stanza . ' è già occupata in quell\'orario. Scegli un\'altro orario o stanza.']);
    }
    ok(['stato' => 'libero', 'messaggio' => 'Slot disponibile: stanza ' . $stanza . ', ' . $ora . '–' . date('H:i', strtotime($ora) + $durata * 60)]);
}

if ($method === 'GET' && $action === 'disponibilita') {
    // Ricerca rapida slot liberi: considera fasce orarie, occupazione stanza e medico già impegnato
    $durata = max(15, min(240, (int)($_GET['durata_min'] ?? 30)));
    $from = valid_date($_GET['from'] ?? null) ?: date('Y-m-d');
    $giorni = max(1, min(14, (int)($_GET['giorni'] ?? 7)));
    $to = date('Y-m-d', strtotime($from . ' +' . ($giorni - 1) . ' days'));
    $specialita_id = (int)($_GET['specialita_id'] ?? 0);
    $medico_id = (int)($_GET['medico_id'] ?? 0);

    // Medici candidati
    $sql = 'SELECT u.id, u.nome_completo, u.specialita_id FROM utenti u WHERE u.ruolo = "medico" AND u.attivo = 1';
    $par = [];
    if ($medico_id) { $sql .= ' AND u.id = ?'; $par[] = $medico_id; }
    elseif ($specialita_id) { $sql .= ' AND u.specialita_id = ?'; $par[] = $specialita_id; }
    $st = $pdo->prepare($sql . ' ORDER BY u.specialita_id, u.nome_completo');
    $st->execute($par);
    $medici = $st->fetchAll();

    // Appuntamenti del periodo (per conflitti stanza e medico); `escludi` = appuntamenti
    // in corso di riprogrammazione: i loro vecchi slot contano come liberati
    $escludi = array_filter(array_map('intval', explode(',', (string)($_GET['escludi'] ?? ''))));
    $st = $pdo->prepare("SELECT id, stanza, medico_id, data, ora, durata_min FROM appuntamenti
                         WHERE data BETWEEN ? AND ? AND stato NOT IN ('annullato', 'spostato')");
    $st->execute([$from, $to]);
    $appsPerData = [];
    foreach ($st->fetchAll() as $a) {
        if ($escludi && in_array((int)$a['id'], $escludi, true)) continue;
        $appsPerData[$a['data']][] = $a;
    }

    // Indisponibilità solo nel periodo richiesto: evita di leggere tutto lo storico.
    $st = $pdo->prepare('SELECT medico_id, data_inizio, data_fine
                         FROM indisponibilita
                         WHERE data_fine >= ? AND data_inizio <= ?');
    $st->execute([$from, $to]);
    $unav = [];
    foreach ($st->fetchAll() as $i) {
        $unav[(int)$i['medico_id']][] = $i;
    }

    // Indice delle fasce per stanza/giorno: elimina array_filter nidificati per ogni medico/slot.
    $fasce = $pdo->query('SELECT stanza, giorno_settimana, ora_inizio, ora_fine, specialita_id, medico_id FROM stanze_fasce')->fetchAll();
    $fasceByRoomDay = [];
    foreach ($fasce as $fascia) {
        $fasceByRoomDay[(int)$fascia['stanza']][(int)$fascia['giorno_settimana']][] = $fascia;
    }

    $oggi = date('Y-m-d');
    $adesso = time();
    $giorniOut = [];
    for ($d = 0; $d < $giorni; $d++) {
        $data = date('Y-m-d', strtotime("$from +$d days"));
        if ($data < $oggi) continue;
        $weekday = (int)date('N', strtotime($data));
        $slots = [];
        $visti = [];
        foreach ($medici as $m) {
            // salta i giorni di indisponibilità del medico
            $inUnav = false;
            foreach ($unav[(int)$m['id']] ?? [] as $i) {
                if ($data >= $i['data_inizio'] && $data <= $i['data_fine']) { $inUnav = true; break; }
            }
            if ($inUnav) continue;
            foreach ([1, 2, 3] as $room) {
                $fasceRoom = $fasceByRoomDay[$room][$weekday] ?? [];
                if ($fasceRoom) {
                    $windows = array_values(array_filter($fasceRoom, fn($f) =>
                        (!$f['specialita_id'] || (int)$f['specialita_id'] === (int)$m['specialita_id']) &&
                        (!$f['medico_id'] || (int)$f['medico_id'] === (int)$m['id'])));
                } else {
                    $windows = [['ora_inizio' => '08:00:00', 'ora_fine' => '20:00:00']]; // stanza non programmata: aperta a tutti
                }
                foreach ($windows as $w) {
                    $start = strtotime($w['ora_inizio']);
                    $end = strtotime($w['ora_fine']);
                    for ($t = $start; $t + $durata * 60 <= $end; $t += 1800) {
                        if ($data === $oggi && $t < $adesso + 1800) continue; // slot già trascorso
                        $ora = date('H:i', $t);
                        $fine = date('H:i', $t + $durata * 60);
                        $key = $ora . '-' . $room;
                        if (isset($visti[$key])) continue;
                        $conflitto = false;
                        foreach ($appsPerData[$data] ?? [] as $a) {
                            $aIni = substr($a['ora'], 0, 5);
                            $aFine = date('H:i', strtotime($a['ora']) + $a['durata_min'] * 60);
                            if ($aIni < $fine && $aFine > $ora &&
                                ((int)$a['stanza'] === $room || (int)$a['medico_id'] === (int)$m['id'])) {
                                $conflitto = true; break;
                            }
                        }
                        if ($conflitto) continue;
                        $visti[$key] = true;
                        $slots[] = ['ora' => $ora, 'fine' => $fine, 'stanza' => $room,
                                    'medico_id' => (int)$m['id'], 'medico' => $m['nome_completo']];
                    }
                }
            }
        }
        usort($slots, fn($x, $y) => [$x['ora'], $x['stanza']] <=> [$y['ora'], $y['stanza']]);
        $giorniOut[] = ['data' => $data, 'slots' => $slots]; // tutti gli slot liberi del giorno
    }
    ok(['giorni' => $giorniOut]);
}

if ($method === 'POST' && $action === 'sposta') {
    // Spostamento su richiesta del paziente: nuova data/ora con storico (vecchio → 'spostato')
    $b = input_post();
    $id = (int)($b['id'] ?? 0);
    $a = riga_appuntamento($id);
    if (!$a) fail('Appuntamento non trovato', 404);
    if ($u['ruolo'] === 'medico' && (int)$a['medico_id'] !== (int)$u['id']) fail('Puoi spostare solo i tuoi appuntamenti', 403);
    if ($a['stato'] === 'spostato') fail('Questo appuntamento è già stato spostato');

    $data = valid_date($b['data'] ?? null) ?: fail('Data non valida');
    $ora = valid_time($b['ora'] ?? null) ?: fail('Ora non valida');
    $durata = max(15, min(240, int_field($b, 'durata_min', (int)$a['durata_min'])));
    $stanza = int_field($b, 'stanza', (int)$a['stanza']);
    if ($stanza < 1 || $stanza > STANZE_MAX) fail('Stanza non valida');

    if (!prenotazione_lock($pdo, $data, $stanza)) {
        fail('Impossibile acquisire il blocco sulla stanza: riprovare', 409);
    }
    if ($e = fascia_conflitto($pdo, $data, $ora, $durata, $stanza, (int)$a['medico_id'])) fail($e, 409);
    if (overlap_conflict($pdo, $data, $ora, $durata, $stanza, $id)) {
        fail('La stanza ' . $stanza . ' è già occupata in quell\'orario', 409);
    }

    $st = $pdo->prepare(
        'INSERT INTO appuntamenti (paziente_id, medico_id, stanza, data, ora, durata_min, motivo, stato, importo, pagato, created_by)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $st->execute([$a['paziente_id'], $a['medico_id'], $stanza, $data, $ora, $durata,
                  $a['motivo'], $a['stato'], $a['importo'], $a['pagato'], $u['id']]);
    $newId = (int)$pdo->lastInsertId();

    // i pagamenti già incassati seguono la visita spostata
    $pdo->prepare('UPDATE pagamenti SET appuntamento_id = ? WHERE appuntamento_id = ?')
        ->execute([$newId, $id]);

    $rimandato = $data . ' ' . substr($ora, 0, 5) . ' (app. #' . $newId . ')';
    $st = $pdo->prepare("UPDATE appuntamenti SET stato = 'spostato', rimandato_a = ? WHERE id = ?");
    $st->execute([$rimandato, $id]);

    prenotazione_unlock($pdo, $data, $stanza);
    audit_log('move', 'appuntamento', $newId, ['vecchio_appuntamento_id' => $id, 'data' => $data, 'ora' => $ora, 'stanza' => $stanza]);
    ok(['id' => $newId, 'rimandato' => $rimandato]);
}

fail('Azione non valida', 404);

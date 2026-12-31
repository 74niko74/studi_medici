<?php
/** Report e statistiche dello studio */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$u = require_login();
$pdo = db();

$da = valid_date($_GET['da'] ?? null);
$a  = valid_date($_GET['a'] ?? null);
$whereVis = "a.stato NOT IN ('annullato', 'spostato')";
$parVis = [];
$whereRic = '1=1';
$parRic = [];
if ($da) { $whereVis .= ' AND a.data >= ?'; $parVis[] = $da; $whereRic .= ' AND r.data >= ?'; $parRic[] = $da; }
if ($a)  { $whereVis .= ' AND a.data <= ?'; $parVis[] = $a;  $whereRic .= ' AND r.data <= ?'; $parRic[] = $a; }

// Il medico vede SOLO i dati delle proprie visite; la segreteria l'intero studio
if ($u['ruolo'] === 'medico') {
    $whereVis .= ' AND a.medico_id = ?';
    $parVis[] = (int)$u['id'];
    $whereRic .= ' AND r.medico_id = ?';
    $parRic[] = (int)$u['id'];
}

// Filtri opzionali del report: per medico e per specialità (solo segreteria;
// per il medico restano implicitamente limitati ai suoi dati)
$fmedico = $u['ruolo'] === 'medico' ? (int)$u['id'] : (int)($_GET['medico_id'] ?? 0);
$fspec = $u['ruolo'] === 'medico' ? 0 : (int)($_GET['specialita_id'] ?? 0);
if ($fmedico) { $whereVis .= ' AND a.medico_id = ?'; $parVis[] = $fmedico; }
if ($fspec) {
    $whereVis .= ' AND EXISTS(SELECT 1 FROM utenti ms WHERE ms.id = a.medico_id AND ms.specialita_id = ?)';
    $parVis[] = $fspec;
}
if ($fmedico && $u['ruolo'] !== 'medico') { $whereRic .= ' AND r.medico_id = ?'; $parRic[] = $fmedico; }
if ($fspec) {
    $whereRic .= ' AND EXISTS(SELECT 1 FROM utenti um WHERE um.id = r.medico_id AND um.specialita_id = ?)';
    $parRic[] = $fspec;
}

// Elenco visite per la sezione Pagamenti (filtrabile: tutte / insoluti / saldati + ricerca paziente)
$action = $_GET['action'] ?? '';
if ($action === 'visite') {
    $stato = in_array($_GET['stato'] ?? 'insoluti', ['insoluti', 'saldati', 'tutte'], true) ? $_GET['stato'] : 'insoluti';
    $q = trim($_GET['q'] ?? '');
    $sql = "SELECT a.id, a.data, a.ora, a.importo, a.pagato,
                   p.nome AS paz_nome, p.cognome AS paz_cognome, p.telefono,
                   m.nome_completo AS medico, sp.nome AS specialita
            FROM appuntamenti a
            JOIN pazienti p ON p.id = a.paziente_id
            JOIN utenti m ON m.id = a.medico_id
            JOIN specialita sp ON sp.id = m.specialita_id
            WHERE a.stato NOT IN ('annullato', 'spostato') AND a.importo > 0";
    $par = [];
    if ($stato === 'insoluti') $sql .= ' AND a.pagato < a.importo';
    if ($stato === 'saldati')  $sql .= ' AND a.pagato >= a.importo';
    if ($q !== '') { $sql .= ' AND (p.cognome LIKE ? OR p.nome LIKE ?)'; $like = "%$q%"; array_push($par, $like, $like); }
    if ($da) { $sql .= ' AND a.data >= ?'; $par[] = $da; }
    if ($a)  { $sql .= ' AND a.data <= ?'; $par[] = $a; }
    if ($u['ruolo'] === 'medico') { $sql .= ' AND a.medico_id = ?'; $par[] = (int)$u['id']; }
    $sql .= ' ORDER BY a.data DESC, a.ora DESC LIMIT 300';
    $st = $pdo->prepare($sql); $st->execute($par);
    ok(['visite' => $st->fetchAll()]);
}

// Giornale incassi (storico pagamenti con filtri da/a e totale)
if ($action === 'ultimi_pagamenti') {
    $da = valid_date($_GET['da'] ?? null);
    $a = valid_date($_GET['a'] ?? null);
    $sql = "SELECT p.id, p.appuntamento_id, p.importo, p.data, a.data AS visita_data, a.ora,
                pz.nome AS paz_nome, pz.cognome AS paz_cognome, sp.nome AS specialita,
                m.nome_completo AS medico, us.nome_completo AS inserito_da
         FROM pagamenti p
         JOIN appuntamenti a ON a.id = p.appuntamento_id
         JOIN pazienti pz ON pz.id = a.paziente_id
         JOIN utenti m ON m.id = a.medico_id
         JOIN specialita sp ON sp.id = m.specialita_id
         LEFT JOIN utenti us ON us.id = p.created_by
         WHERE 1=1";
    // filtro data: 'incasso' (quando è stato registrato il pagamento) o 'visita' (quando è avvenuta la visita)
    $per = ($_GET['per'] ?? 'incasso') === 'visita' ? 'visita' : 'incasso';
    $colData = $per === 'visita' ? 'DATE(a.data)' : 'DATE(p.data)';
    $colData2 = $per === 'visita' ? 'DATE(a2.data)' : 'DATE(p.data)';
    $par = [];
    if ($da) { $sql .= " AND $colData >= ?"; $par[] = $da; }
    if ($a)  { $sql .= " AND $colData <= ?"; $par[] = $a; }
    $medicoId = $u['ruolo'] === 'medico' ? (int)$u['id'] : (int)($_GET['medico_id'] ?? 0);
    if ($medicoId) { $sql .= ' AND a.medico_id = ?'; $par[] = $medicoId; }
    $sql .= ' ORDER BY p.data DESC, p.id DESC LIMIT 100';
    $st = $pdo->prepare($sql); $st->execute($par);
    $st2 = $pdo->prepare("SELECT COALESCE(SUM(p.importo),0) t FROM pagamenti p
        JOIN appuntamenti a2 ON a2.id = p.appuntamento_id WHERE 1=1"
        . ($da ? " AND $colData2 >= ?" : '') . ($a ? " AND $colData2 <= ?" : '')
        . ($medicoId ? ' AND a2.medico_id = ?' : ''));
    $st2->execute($par);
    ok(['pagamenti' => $st->fetchAll(), 'totale' => (float)$st2->fetch()['t']]);
}

// 1) Numero visite per specialità medica
$st = $pdo->prepare(
    "SELECT sp.nome AS specialita, COUNT(*) visite,
            COALESCE(SUM(a.importo),0) fatturato, COALESCE(SUM(a.pagato),0) incassato
     FROM appuntamenti a
     JOIN utenti m ON m.id = a.medico_id
     JOIN specialita sp ON sp.id = m.specialita_id
     WHERE $whereVis
     GROUP BY sp.nome ORDER BY visite DESC");
$st->execute($parVis);
$visite_specialita = $st->fetchAll();

// 2) Prodotti prescritti
$st = $pdo->prepare(
    "SELECT f.prodotto, COUNT(*) n_prescrizioni
     FROM ricette_farmaci f
     JOIN ricette r ON r.id = f.ricetta_id
     WHERE $whereRic
     GROUP BY f.prodotto ORDER BY n_prescrizioni DESC, f.prodotto LIMIT 20");
$st->execute($parRic);
$top_prodotti = $st->fetchAll();

/* Contabilità corretta: la data contabile dell'incasso è la DATA DEL PAGAMENTO
   (quando i soldi arrivano), non la data della visita né quella di inserimento
   dell'appuntamento. Il fatturato resta per data visita (competenza). */
$parInc = [];
if ($da) { $parInc[] = $da; }
if ($a)  { $parInc[] = $a; }
$whereInc = '1=1' . ($da ? ' AND DATE(pg.data) >= ?' : '') . ($a ? ' AND DATE(pg.data) <= ?' : '');
$whereIncJoin = '';
if ($u['ruolo'] === 'medico') { $whereIncJoin = ' JOIN appuntamenti am ON am.id = pg.appuntamento_id'; $whereInc .= ' AND am.medico_id = ?'; $parInc[] = (int)$u['id']; }
elseif ($fmedico || $fspec) { $whereIncJoin = ' JOIN appuntamenti am ON am.id = pg.appuntamento_id'; }
if ($fmedico && $u['ruolo'] !== 'medico') { $whereInc .= ' AND am.medico_id = ?'; $parInc[] = $fmedico; }
if ($fspec) {
    $whereInc .= ' AND EXISTS(SELECT 1 FROM utenti um2 WHERE um2.id = am.medico_id AND um2.specialita_id = ?)';
    $parInc[] = $fspec;
}

// 3) Andamento mensile — fatturato per mese di visita, incassato per mese di pagamento
$st = $pdo->prepare("SELECT DATE_FORMAT(a.data,'%Y-%m') mese, COUNT(*) visite, SUM(a.importo) fatturato
     FROM appuntamenti a WHERE $whereVis GROUP BY mese");
$st->execute($parVis);
$fattM = [];
foreach ($st->fetchAll() as $r) $fattM[$r['mese']] = $r;
$st = $pdo->prepare("SELECT DATE_FORMAT(DATE(pg.data),'%Y-%m') mese, SUM(pg.importo) incassato
     FROM pagamenti pg$whereIncJoin WHERE $whereInc GROUP BY mese");
$st->execute($parInc);
$incM = [];
foreach ($st->fetchAll() as $r) $incM[$r['mese']] = $r;
$mesi = array_unique(array_merge(array_keys($fattM), array_keys($incM)));
sort($mesi);
$mensile = array_slice(array_map(function ($m) use ($fattM, $incM) {
    return ['mese' => $m, 'visite' => (int)($fattM[$m]['visite'] ?? 0),
            'fatturato' => (float)($fattM[$m]['fatturato'] ?? 0), 'incassato' => (float)($incM[$m]['incassato'] ?? 0)];
}, $mesi), -12);

// 4) Totali — incassato = pagamenti effettivi nel periodo; insoluti = residuo delle visite non saldate
$st = $pdo->prepare(
    "SELECT COUNT(*) visite_totali, COALESCE(SUM(a.importo),0) fatturato,
            COALESCE(SUM(CASE WHEN a.importo > a.pagato THEN a.importo - a.pagato ELSE 0 END),0) insoluti
     FROM appuntamenti a WHERE $whereVis");
$st->execute($parVis);
$totali = $st->fetch();
$st = $pdo->prepare("SELECT COALESCE(SUM(pg.importo),0) incassato FROM pagamenti pg$whereIncJoin WHERE $whereInc");
$st->execute($parInc);
$totali['incassato'] = (float)$st->fetch()['incassato'];

// 5) Elenco insoluti (visite non saldate)
$st = $pdo->prepare(
    "SELECT a.id, a.data, a.ora, a.importo, a.pagato,
            (a.importo - a.pagato) AS residuo,
            p.nome AS paz_nome, p.cognome AS paz_cognome, p.telefono,
            m.nome_completo AS medico, sp.nome AS specialita
     FROM appuntamenti a
     JOIN pazienti p ON p.id = a.paziente_id
     JOIN utenti m ON m.id = a.medico_id
     JOIN specialita sp ON sp.id = m.specialita_id
     WHERE $whereVis AND a.importo > a.pagato
     ORDER BY a.data ASC");
$st->execute($parVis);
$insoluti = $st->fetchAll();

// 6) Ricette per tipo
$st = $pdo->prepare(
    "SELECT r.tipo, COUNT(*) n FROM ricette r WHERE $whereRic GROUP BY r.tipo");
$st->execute($parRic);
$ricette_tipo = $st->fetchAll();

ok([
    'visite_specialita' => $visite_specialita,
    'top_prodotti' => $top_prodotti,
    'mensile' => $mensile,
    'totali' => $totali,
    'insoluti' => $insoluti,
    'ricette_tipo' => $ricette_tipo,
]);

<?php
/** Anagrafica ATC ufficiale e correlazione con i medicinali */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$u = require_login();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

function atc_livello(string $codice): int {
    $len = strlen(trim($codice));
    if ($len === 1) return 1;
    if ($len === 3) return 2;
    if ($len === 4) return 3;
    if ($len === 5) return 4;
    if ($len >= 7) return 5;
    return 0;
}

function atc_da_origine(array $prodotto): string {
    $diretto = strtoupper(trim((string)($prodotto['atc'] ?? '')));
    if ($diretto !== '') return $diretto;
    $source = json_decode((string)($prodotto['dati_origine'] ?? ''), true);
    if (!is_array($source)) return '';
    foreach (['CODICE_ATC', 'Codice ATC', 'ATC', 'codice_atc'] as $alias) {
        if (isset($source[$alias]) && trim((string)$source[$alias]) !== '') {
            return strtoupper(trim((string)$source[$alias]));
        }
    }
    return '';
}

if ($method === 'GET' && ($action === '' || $action === 'list')) {
    $q = trim($_GET['q'] ?? '');
    $limit = max(1, min(1000, (int)($_GET['limit'] ?? 100)));
    $sql = 'SELECT a.codice, a.descrizione, a.livello,
                   COUNT(pa.prodotto_id) AS prodotti_collegati
            FROM anagrafica_atc a
            LEFT JOIN prodotto_atc pa ON pa.codice_atc = a.codice
            WHERE 1=1';
    $params = [];
    if ($q !== '') {
        $sql .= ' AND (a.codice LIKE ? OR a.descrizione LIKE ?)';
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
    }
    $sql .= ' GROUP BY a.codice, a.descrizione, a.livello
              ORDER BY a.codice LIMIT ' . $limit;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    ok(['atc' => $st->fetchAll()]);
}

if ($method === 'POST' && $action === 'import') {
    if ($u['ruolo'] !== 'medico') fail('Importazione riservata ai medici', 403);
    $b = input_post();
    $rows = $b['rows'] ?? [];
    if (!is_array($rows) || !$rows) fail('Nessuna riga ATC da importare');

    $insert = $pdo->prepare('INSERT INTO anagrafica_atc (codice, descrizione, livello, updated_at)
        VALUES (?,?,?,NOW())
        ON DUPLICATE KEY UPDATE descrizione=VALUES(descrizione), livello=VALUES(livello), updated_at=NOW()');

    $importati = 0;
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $source = [];
        if (isset($row['header'], $row['values']) && is_array($row['header']) && is_array($row['values'])) {
            foreach ($row['header'] as $i => $header) {
                $source[trim((string)$header)] = trim((string)($row['values'][$i] ?? ''));
            }
        } else {
            $source = $row;
        }

        $codice = '';
        $descrizione = '';
        foreach ($source as $header => $value) {
            $key = mb_strtolower(trim((string)$header));
            if (in_array($key, ['codice_atc', 'codice atc', 'atc'], true)) $codice = strtoupper(trim((string)$value));
            if (in_array($key, ['descrizione', 'descrizione atc', 'nome'], true)) $descrizione = trim((string)$value);
        }
        if ($codice === '') continue;
        $insert->execute([$codice, $descrizione, atc_livello($codice)]);
        $importati++;
    }

    $prodotti = $pdo->query("SELECT id, atc, dati_origine FROM prodotti WHERE tipo='Farmaco'")->fetchAll();
    $link = $pdo->prepare('INSERT IGNORE INTO prodotto_atc (prodotto_id, codice_atc) VALUES (?,?)');
    $collegati = 0;
    foreach ($prodotti as $prodotto) {
        $codice = atc_da_origine($prodotto);
        if ($codice === '') continue;
        $known = $pdo->prepare('SELECT COUNT(*) c FROM anagrafica_atc WHERE codice=?');
        $known->execute([$codice]);
        if (!(int)$known->fetch()['c']) continue;
        $link->execute([(int)$prodotto['id'], $codice]);
        $collegati += $link->rowCount();
    }

    audit_log('import', 'anagrafica_atc', null, ['righe' => $importati, 'collegamenti' => $collegati]);
    ok(['importati' => $importati, 'collegamenti' => $collegati]);
}

if ($method === 'POST' && $action === 'correlate') {
    if ($u['ruolo'] !== 'medico') fail('Correlazione riservata ai medici', 403);
    $prodotti = $pdo->query("SELECT id, atc, dati_origine FROM prodotti WHERE tipo='Farmaco'")->fetchAll();
    $link = $pdo->prepare('INSERT IGNORE INTO prodotto_atc (prodotto_id, codice_atc) VALUES (?,?)');
    $collegati = 0;
    foreach ($prodotti as $prodotto) {
        $codice = atc_da_origine($prodotto);
        if ($codice === '') continue;
        $known = $pdo->prepare('SELECT COUNT(*) c FROM anagrafica_atc WHERE codice=?');
        $known->execute([$codice]);
        if (!(int)$known->fetch()['c']) continue;
        $link->execute([(int)$prodotto['id'], $codice]);
        $collegati += $link->rowCount();
    }
    ok(['collegamenti' => $collegati]);
}

fail('Azione non valida', 404);

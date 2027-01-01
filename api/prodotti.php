<?php
/** Prontuario prodotti */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$u = require_login();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? input_post()['action'] ?? '';

if ($method === 'GET' && $action === '') {
    $q = trim($_GET['q'] ?? '');
    $tipo = trim($_GET['tipo'] ?? '');
    $fascia = strtoupper(trim($_GET['fascia'] ?? ''));
    $limit = max(1, min(30, (int)($_GET['limit'] ?? 30)));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $hasTipo = db()->query("SHOW COLUMNS FROM prodotti LIKE 'tipo'")->fetch();
    $hasAic = db()->query("SHOW COLUMNS FROM prodotti LIKE 'codice_aic'")->fetch();
    $columns = $hasAic
        ? 'id, nome, principio_attivo, tipo, codice_aic, fascia, forma, confezione, ditta, atc, dati_origine'
        : ($hasTipo ? 'id, nome, principio_attivo, tipo' : 'id, nome, principio_attivo');
    $where = [];
    $params = [];
    if ($q !== '') {
        $where[] = '(nome LIKE ? OR principio_attivo LIKE ?)';
        $params[] = '%' . $q . '%';
        $params[] = '%' . $q . '%';
    }
    if ($tipo !== '' && $tipo !== 'Tutti') {
        $where[] = 'tipo = ?';
        $params[] = $tipo;
    }
    if ($fascia !== '' && $fascia !== 'Tutti') {
        $where[] = 'fascia LIKE ?';
        $params[] = '%' . $fascia . '%';
    }

    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $countSt = db()->prepare('SELECT COUNT(*) c FROM prodotti' . $whereSql);
    $countSt->execute($params);
    $totale = (int)$countSt->fetch()['c'];
    $pages = max(1, (int)ceil($totale / $limit));
    $page = min($page, $pages);
    $offset = ($page - 1) * $limit;

    $st = db()->prepare(
        "SELECT $columns FROM prodotti" . $whereSql . " ORDER BY nome LIMIT $limit OFFSET $offset");
    $st->execute($params);
    $prodotti = $st->fetchAll();
    if ($prodotti) {
        $ids = array_map(fn($p) => (int)$p['id'], $prodotti);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $atcSt = db()->prepare("SELECT pa.prodotto_id, pa.codice_atc,
                                       a.descrizione
                                FROM prodotto_atc pa
                                JOIN anagrafica_atc a ON a.codice=pa.codice_atc
                                WHERE pa.prodotto_id IN ($placeholders)
                                ORDER BY pa.codice_atc");
        $atcSt->execute($ids);
        $atcByProduct = [];
        foreach ($atcSt->fetchAll() as $row) {
            $atcByProduct[(int)$row['prodotto_id']][] = [
                'codice' => $row['codice_atc'],
                'descrizione' => $row['descrizione'],
            ];
        }
        foreach ($prodotti as &$p) {
            $p['atc_anagrafica'] = $atcByProduct[(int)$p['id']] ?? [];
        }
        unset($p);
    }
    if (!$hasTipo) {
        foreach ($prodotti as &$p) $p['tipo'] = 'Farmaco';
    }
    ok(['prodotti' => $prodotti, 'totale' => $totale, 'page' => $page, 'pages' => $pages, 'limit' => $limit]);
}

if ($method !== 'POST') fail('Azione non valida', 404);
if ($u['ruolo'] !== 'medico') fail('Operazione riservata ai medici', 403);

$b = input_post();
$action = str_field($b, 'action', $action);

if ($action === 'create' || $action === 'update') {
    $nome = str_field($b, 'nome');
    $principio = str_field($b, 'principio_attivo');
    $tipo = str_field($b, 'tipo', 'Farmaco');
    $codiceAic = str_field($b, 'codice_aic');
    $fascia = strtoupper(str_field($b, 'fascia'));
    $forma = str_field($b, 'forma');
    $confezione = str_field($b, 'confezione');
    $ditta = str_field($b, 'ditta');
    $atc = str_field($b, 'atc');
    $tipi = ['Farmaco', 'Dispositivo medico', 'Parafarmaco', 'Integratore', 'Dermocosmesi'];
    if ($nome === '') fail('Nome prodotto obbligatorio');
    if (!in_array($tipo, $tipi, true)) fail('Tipo prodotto non valido');
    if ($tipo === 'Farmaco' && $principio === '') fail('Principio attivo obbligatorio per i farmaci');
    $datiOrigine = $b['dati_origine'] ?? [];
    $jsonOrigine = is_array($datiOrigine) ? json_encode($datiOrigine, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;

    $hasTipo = db()->query("SHOW COLUMNS FROM prodotti LIKE 'tipo'")->fetch();
    if (!$hasTipo) db()->exec("ALTER TABLE prodotti ADD COLUMN tipo VARCHAR(30) NOT NULL DEFAULT 'Farmaco'");

    if ($action === 'create') {
        $st = db()->prepare('INSERT INTO prodotti
            (nome, principio_attivo, tipo, codice_aic, fascia, forma, confezione, ditta, atc, dati_origine)
            VALUES (?,?,?,?,?,?,?,?,?,?)');
        try {
            $st->execute([$nome, $principio, $tipo, $codiceAic, $fascia, $forma, $confezione, $ditta, $atc, $jsonOrigine ?: null]);
        } catch (PDOException $e) {
            fail('Esiste già un prodotto con questo nome', 409);
        }
        $id = (int)db()->lastInsertId();
        if ($atc !== '') {
            $known = db()->prepare('SELECT COUNT(*) c FROM anagrafica_atc WHERE codice=?');
            $known->execute([strtoupper($atc)]);
            if ((int)$known->fetch()['c']) {
                db()->prepare('INSERT IGNORE INTO prodotto_atc (prodotto_id,codice_atc) VALUES (?,?)')
                    ->execute([$id, strtoupper($atc)]);
            }
        }
        audit_log('create', 'prodotto', $id, ['nome' => $nome]);
        ok(['id' => $id]);
    }

    $id = int_field($b, 'id');
    if (!$id) fail('Prodotto non valido');
    $st = db()->prepare('UPDATE prodotti SET
        nome=?, principio_attivo=?, tipo=?, codice_aic=?, fascia=?, forma=?, confezione=?, ditta=?, atc=?, dati_origine=?
        WHERE id=?');
    try {
        $st->execute([$nome, $principio, $tipo, $codiceAic, $fascia, $forma, $confezione, $ditta, $atc, $jsonOrigine ?: null, $id]);
    } catch (PDOException $e) {
        fail('Esiste già un prodotto con questo nome', 409);
    }
    db()->prepare('DELETE FROM prodotto_atc WHERE prodotto_id=?')->execute([$id]);
    if ($atc !== '') {
        $known = db()->prepare('SELECT COUNT(*) c FROM anagrafica_atc WHERE codice=?');
        $known->execute([strtoupper($atc)]);
        if ((int)$known->fetch()['c']) {
            db()->prepare('INSERT IGNORE INTO prodotto_atc (prodotto_id,codice_atc) VALUES (?,?)')
                ->execute([$id, strtoupper($atc)]);
        }
    }
    audit_log('update', 'prodotto', $id, ['nome' => $nome]);
    ok();
}

if ($action === 'import') {
    $rows = $b['rows'] ?? [];
    if (!is_array($rows) || !$rows) fail('Nessuna riga da importare');

    db()->exec("ALTER TABLE prodotti
        ADD COLUMN IF NOT EXISTS codice_aic VARCHAR(20) NOT NULL DEFAULT '',
        ADD COLUMN IF NOT EXISTS fascia VARCHAR(10) NOT NULL DEFAULT '',
        ADD COLUMN IF NOT EXISTS forma VARCHAR(100) NOT NULL DEFAULT '',
        ADD COLUMN IF NOT EXISTS confezione VARCHAR(150) NOT NULL DEFAULT '',
        ADD COLUMN IF NOT EXISTS ditta VARCHAR(150) NOT NULL DEFAULT '',
        ADD COLUMN IF NOT EXISTS atc VARCHAR(20) NOT NULL DEFAULT '',
        ADD COLUMN IF NOT EXISTS dati_origine JSON NULL");

    $insert = db()->prepare('INSERT INTO prodotti
        (nome, principio_attivo, tipo, codice_aic, fascia, forma, confezione, ditta, atc, dati_origine)
        VALUES (?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
        principio_attivo=VALUES(principio_attivo), tipo=VALUES(tipo), codice_aic=VALUES(codice_aic),
        fascia=VALUES(fascia), forma=VALUES(forma), confezione=VALUES(confezione),
        ditta=VALUES(ditta), atc=VALUES(atc), dati_origine=VALUES(dati_origine)');

    $importati = 0;
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $headers = $row['header'] ?? [];
        $values = $row['values'] ?? [];
        $source = [];
        if (is_array($headers) && is_array($values)) {
            foreach ($headers as $i => $header) {
                $source[(string)$header] = (string)($values[$i] ?? '');
            }
        } else {
            $source = $row;
        }

        $pick = function(array $aliases) use ($source): string {
            foreach ($aliases as $alias) {
                foreach ($source as $header => $value) {
                    if (mb_strtolower(trim((string)$header)) === mb_strtolower($alias)) {
                        return trim((string)$value);
                    }
                }
            }
            return '';
        };

        $nome = $pick(['Denominazione', 'Nome', 'Nome Prodotto', 'Specialità', 'Specialita', 'PRODOTTO']);
        $principio = $pick(['Principio attivo', 'Principi attivi', 'SOSTANZA', 'Sostanza attiva']);
        $aic = $pick(['Codice AIC', 'AIC', 'Codice AIC 6 cifre', 'CODICE AIC']);
        $fascia = strtoupper($pick(['Fascia', 'Classe', 'CLASSE', 'Fascia di appartenenza']));
        $forma = $pick(['Forma farmaceutica', 'Forma', 'FORMA']);
        $confezione = $pick(['Confezione', 'Confezioni', 'Descrizione confezione', 'Dosi']);
        $ditta = $pick(['Ditta', 'Titolare AIC', 'Società', 'DITTA']);
        $atc = $pick(['Codice ATC', 'ATC']);
        if ($nome === '') continue;
        $tipo = str_contains(strtoupper($fascia), 'C') ? 'Farmaco' : 'Farmaco';
        $json = json_encode($source, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        try {
            $insert->execute([$nome, $principio, $tipo, $aic, $fascia, $forma, $confezione, $ditta, $atc, $json ?: null]);
            $importati++;
        } catch (Throwable $e) {
            continue;
        }
    }

    audit_log('import', 'prodotto', null, ['righe' => $importati]);
    ok(['importati' => $importati]);
}

if ($action === 'delete') {
    $id = int_field($b, 'id');
    if (!$id) fail('Prodotto non valido');
    $st = db()->prepare('SELECT nome FROM prodotti WHERE id=?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) fail('Prodotto non trovato', 404);
    db()->prepare('DELETE FROM prodotti WHERE id=?')->execute([$id]);
    audit_log('delete', 'prodotto', $id, ['nome' => $row['nome']]);
    ok();
}

fail('Azione non valida', 404);

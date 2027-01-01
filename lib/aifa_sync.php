<?php
/** Sincronizzazione ufficiale dei dati AIFA nel Prontuario */

function aifa_download_csv(string $url): string {
    $baseDir = dirname(__DIR__) . '/uploads/aifa-sync';
    if (!is_dir($baseDir)) {
        if (!@mkdir($baseDir, 0777, true) && !is_dir($baseDir)) {
            throw new RuntimeException('Impossibile creare la cartella temporanea AIFA');
        }
    }
    @chmod($baseDir, 0777);
    if (!is_writable($baseDir)) {
        throw new RuntimeException('Cartella temporanea AIFA non scrivibile: ' . $baseDir);
    }

    $temp = $baseDir . '/aifa_' . bin2hex(random_bytes(8)) . '.csv';
    $handle = @fopen($temp, 'wb');
    if (!$handle) {
        throw new RuntimeException('Impossibile creare il file temporaneo AIFA in ' . $baseDir);
    }

    $ch = curl_init($url);
    $file = $handle;
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_FAILONERROR => true,
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_TIMEOUT => 300,
        CURLOPT_FILE => $file,
        CURLOPT_USERAGENT => 'StudiMedici/1.0 AIFA-Sync',
    ]);
    $ok = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    fclose($file);

    if (!$ok || $httpCode < 200 || $httpCode >= 300) {
        @unlink($temp);
        throw new RuntimeException('Download AIFA fallito (HTTP ' . $httpCode . ')' . ($error ? ': ' . $error : ''));
    }
    if (!filesize($temp)) {
        @unlink($temp);
        throw new RuntimeException('Il file AIFA scaricato è vuoto');
    }
    return $temp;
}

function aifa_normalizza_testo(string $text): string {
    $text = str_replace("\r\n", "\n", $text);
    $text = str_replace("\r", "\n", $text);
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
    if (!mb_check_encoding($text, 'UTF-8')) {
        $converted = iconv('WINDOWS-1252', 'UTF-8//IGNORE', $text);
        if ($converted !== false) $text = $converted;
    }
    $text = str_replace('�', '€', $text);
    return $text;
}

function aifa_csv_apri(string $path, string $delimiter = ';'): array {
    $handle = fopen($path, 'rb');
    if (!$handle) throw new RuntimeException('Impossibile aprire il file CSV temporaneo');
    $header = fgetcsv($handle, 0, $delimiter, '"', '');
    if (!$header) {
        fclose($handle);
        throw new RuntimeException('Intestazioni CSV AIFA non trovate');
    }
    $header = array_map(fn($v) => mb_strtolower(aifa_normalizza_testo(trim((string)$v))), $header);
    return [$handle, $header];
}

function aifa_valore(array $source, array $aliases): string {
    foreach ($aliases as $alias) {
        $alias = mb_strtolower(trim($alias));
        if (array_key_exists($alias, $source)) return trim((string)$source[$alias]);
    }
    return '';
}

function aifa_atc_livello(string $codice): int {
    $len = strlen(trim($codice));
    if ($len === 1) return 1;
    if ($len === 3) return 2;
    if ($len === 4) return 3;
    if ($len === 5) return 4;
    if ($len >= 7) return 5;
    return 0;
}

function sincronizza_prontuario_aifa(PDO $pdo): array {
    $urls = [
        'atc' => 'https://drive.aifa.gov.it/farmaci/atc.csv',
        'a' => 'https://www.aifa.gov.it/documents/20142/3815901/Classe-A_per_nome-commerciale_31-07-2026.csv',
        'h' => 'https://www.aifa.gov.it/documents/20142/3815901/Classe-H_per_nome-commerciale_31-07-2026.csv',
        'registry' => 'https://drive.aifa.gov.it/farmaci/confezioni_fornitura.csv',
    ];

    $files = [];
    $pdo->beginTransaction();
    try {
        foreach ($urls as $key => $url) $files[$key] = aifa_download_csv($url);

        [$handle, $header] = aifa_csv_apri($files['registry'], ';');
        $registry = [];
        $registryCount = 0;
        while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
            if (count($row) !== count($header)) continue;
            $source = [];
            foreach ($header as $i => $key) {
                $source[$key] = aifa_normalizza_testo(trim((string)($row[$i] ?? ''), " \t\n\r\0\x0B\x22"));
            }
            $aic = aifa_valore($source, ['codice_aic']);
            $atc = strtoupper(aifa_valore($source, ['codice_atc']));
            if ($aic !== '' && $atc !== '') {
                $registry[ltrim($aic, '0')] = $atc;
                $registry[$aic] = $atc;
                $registryCount++;
            }
        }
        fclose($handle);

        [$handle, $header] = aifa_csv_apri($files['atc'], ';');
        $insertAtc = $pdo->prepare('INSERT INTO anagrafica_atc (codice, descrizione, livello, updated_at)
            VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE descrizione=VALUES(descrizione),
            livello=VALUES(livello), updated_at=NOW()');
        $atcCount = 0;
        while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
            if (count($row) !== count($header)) continue;
            $source = [];
            foreach ($header as $i => $key) {
                $source[$key] = aifa_normalizza_testo(trim((string)($row[$i] ?? ''), " \t\n\r\0\x0B\x22"));
            }
            $codice = strtoupper(aifa_valore($source, ['codice_atc', 'codice atc', 'atc']));
            $descrizione = aifa_valore($source, ['descrizione', 'descrizione atc', 'nome']);
            if ($codice === '') continue;
            $insertAtc->execute([$codice, $descrizione, aifa_atc_livello($codice)]);
            $atcCount++;
        }
        fclose($handle);

        $insertProdotto = $pdo->prepare('INSERT INTO prodotti
            (nome, principio_attivo, tipo, codice_aic, fascia, forma, confezione, ditta, atc, dati_origine)
            VALUES (?,?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE principio_attivo=VALUES(principio_attivo), tipo=VALUES(tipo),
            codice_aic=VALUES(codice_aic), fascia=VALUES(fascia), forma=VALUES(forma),
            confezione=VALUES(confezione), ditta=VALUES(ditta), atc=VALUES(atc), dati_origine=VALUES(dati_origine)');

        $prodottoCount = 0;
        foreach (['a' => 'A', 'h' => 'H'] as $key => $fascia) {
            [$handle, $header] = aifa_csv_apri($files[$key], ';');
            while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
                if (count($row) !== count($header)) continue;
                $source = [];
                foreach ($header as $i => $name) {
                    $source[$name] = aifa_normalizza_testo(trim((string)($row[$i] ?? ''), " \t\n\r\0\x0B\x22"));
                }
                $principio = aifa_valore($source, ['principio attivo']);
                $confezione = aifa_valore($source, ['denominazione e confezione']);
                $aic = aifa_valore($source, ['aic', 'codice aic', 'codice aic 6 cifre']);
                $ditta = aifa_valore($source, ['titolare aic']);
                if ($confezione === '' || $aic === '') continue;

                $atc = $registry[ltrim($aic, '0')] ?? $registry[$aic] ?? '';
                $json = json_encode($source, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $insertProdotto->execute([
                    $confezione,
                    $principio,
                    'Farmaco',
                    $aic,
                    $fascia,
                    '',
                    $confezione,
                    $ditta,
                    $atc,
                    $json ?: null,
                ]);
                $prodottoCount++;
            }
            fclose($handle);
        }

        $link = $pdo->prepare('INSERT IGNORE INTO prodotto_atc (prodotto_id, codice_atc)
            SELECT p.id, p.atc FROM prodotti p
            WHERE p.tipo="Farmaco" AND p.atc<>""
              AND EXISTS (SELECT 1 FROM anagrafica_atc a WHERE a.codice=p.atc)');
        $link->execute();
        $collegamenti = (int)$pdo->query('SELECT COUNT(*) c FROM prodotto_atc')->fetch()['c'];

        $pdo->prepare('INSERT INTO sincronizzazioni_prontuario
            (id, ultima_sync, stato, righe_atc, righe_farmaci, collegamenti_atc, messaggio, updated_at)
            VALUES (1,NOW(),"ok",?,?,?,"Sincronizzazione AIFA completata",NOW())
            ON DUPLICATE KEY UPDATE ultima_sync=NOW(), stato="ok", righe_atc=VALUES(righe_atc),
            righe_farmaci=VALUES(righe_farmaci), collegamenti_atc=VALUES(collegamenti_atc),
            messaggio=VALUES(messaggio), updated_at=NOW()')
            ->execute([$atcCount, $prodottoCount, $collegamenti]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pdo->prepare('INSERT INTO sincronizzazioni_prontuario
            (id, ultima_sync, stato, messaggio, updated_at)
            VALUES (1,NOW(),"errore",?,NOW())
            ON DUPLICATE KEY UPDATE ultima_sync=NOW(), stato="errore", messaggio=VALUES(messaggio), updated_at=NOW()')
            ->execute([substr($e->getMessage(), 0, 255)]);
        throw $e;
    } finally {
        foreach ($files as $file) @unlink($file);
        $syncDir = dirname(__DIR__) . '/uploads/aifa-sync';
        if (is_dir($syncDir)) {
            foreach (glob($syncDir . '/aifa_*.csv') ?: [] as $oldFile) {
                $age = time() - (int)@filemtime($oldFile);
                if ($age > 3600) @unlink($oldFile);
            }
        }
    }

    return [
        'righe_atc' => $atcCount,
        'righe_farmaci' => $prodottoCount,
        'collegamenti_atc' => $collegamenti,
        'righe_registry' => $registryCount,
    ];
}

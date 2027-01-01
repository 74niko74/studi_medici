<?php
/**
 * install.php — crea database, tabelle e dati iniziali.
 * L'installer è disabilitato di default; abilitarlo solo per il setup iniziale
 * con STUDIO_INSTALL_ENABLED=1 nell'ambiente di Apache/PHP.
 * Idempotente: inserisce i dati di partenza solo se le tabelle sono vuote.
 */
if (getenv('STUDIO_INSTALL_ENABLED') !== '1' && PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Installazione disabilitata. Impostare STUDIO_INSTALL_ENABLED=1 solo durante il setup iniziale.';
    exit;
}

$config = require __DIR__ . '/config.php';
$GLOBALS['config'] = $config;
require_once __DIR__ . '/lib/util.php';
require_once __DIR__ . '/lib/db.php';

header('Content-Type: text/html; charset=utf-8');

$messages = [];
try {
    // 1) Database
    $c = $GLOBALS['config']['db'];
    $pdoRoot = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=%s', $c['host'], $c['port'], $c['charset']),
        $c['user'], $c['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $pdoRoot->exec("CREATE DATABASE IF NOT EXISTS `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $messages[] = "Database `{$c['name']}` pronto.";

    $pdo = db();

    // 2) Tabelle (rimuove le righe di commento, poi esegue ogni statement)
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        $stmt = trim(preg_replace('/^\s*--.*$/m', '', $stmt));
        if ($stmt !== '') $pdo->exec($stmt);
    }
    $messages[] = 'Tabelle create (CREATE TABLE IF NOT EXISTS).';

    // Migrazione: tipo del prodotto nel prontuario
    $hasTipoProdotto = $pdo->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'prodotti' AND COLUMN_NAME = 'tipo'")->fetch()['c'];
    if (!$hasTipoProdotto) {
        $pdo->exec("ALTER TABLE prodotti ADD COLUMN tipo VARCHAR(30) NOT NULL DEFAULT 'Farmaco'");
        $messages[] = 'Aggiunta colonna tipo ai prodotti.';
    }

    // Migrazione: dati ufficiali prodotti AIFA nel prontuario
    $colonneProdotti = [
        'codice_aic' => "VARCHAR(20) NOT NULL DEFAULT ''",
        'fascia' => "VARCHAR(10) NOT NULL DEFAULT ''",
        'forma' => "VARCHAR(100) NOT NULL DEFAULT ''",
        'confezione' => "VARCHAR(150) NOT NULL DEFAULT ''",
        'ditta' => "VARCHAR(150) NOT NULL DEFAULT ''",
        'atc' => "VARCHAR(20) NOT NULL DEFAULT ''",
        'dati_origine' => 'JSON NULL',
    ];
    foreach ($colonneProdotti as $colonna => $definizione) {
        $presente = $pdo->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'prodotti' AND COLUMN_NAME = '$colonna'")->fetch()['c'];
        if (!$presente) {
            $pdo->exec("ALTER TABLE prodotti ADD COLUMN $colonna $definizione");
            $messages[] = 'Aggiunta colonna prodotti ' . $colonna . '.';
        }
    }

    // Migrazione: anagrafica ATC separata e correlazione molti-a-molti con i prodotti
    $hasAtc = $pdo->query("SELECT COUNT(*) c FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'anagrafica_atc'")->fetch()['c'];
    if (!$hasAtc) {
        $pdo->exec("CREATE TABLE anagrafica_atc (
            codice VARCHAR(20) NOT NULL PRIMARY KEY,
            descrizione VARCHAR(255) NOT NULL DEFAULT '',
            livello TINYINT NOT NULL DEFAULT 0,
            updated_at DATETIME NULL,
            INDEX idx_atc_descrizione (descrizione)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $messages[] = 'Aggiunta anagrafica ATC.';
    }

    $hasProdottoAtc = $pdo->query("SELECT COUNT(*) c FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'prodotto_atc'")->fetch()['c'];
    if (!$hasProdottoAtc) {
        $pdo->exec("CREATE TABLE prodotto_atc (
            prodotto_id INT NOT NULL,
            codice_atc VARCHAR(20) NOT NULL,
            PRIMARY KEY (prodotto_id, codice_atc),
            INDEX idx_prodotto_atc_codice (codice_atc),
            FOREIGN KEY (prodotto_id) REFERENCES prodotti(id) ON DELETE CASCADE,
            FOREIGN KEY (codice_atc) REFERENCES anagrafica_atc(codice) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $messages[] = 'Aggiunta correlazione prodotti-ATC.';
    }

    // Migrazione: denominazioni ufficiali AIFA possono superare 150 caratteri
    $lunghezzaNome = (int)$pdo->query("SELECT CHARACTER_MAXIMUM_LENGTH lunghezza FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='{$c['name']}' AND TABLE_NAME='prodotti' AND COLUMN_NAME='nome'")->fetch()['lunghezza'];
    if ($lunghezzaNome > 0 && $lunghezzaNome < 255) {
        $pdo->exec('ALTER TABLE prodotti MODIFY nome VARCHAR(255) NOT NULL UNIQUE');
        $messages[] = 'Aumentata dimensione nome prodotti a 255 caratteri.';
    }

    foreach ([
        'confezione' => 'VARCHAR(255) NOT NULL DEFAULT \"\"',
        'ditta' => 'VARCHAR(255) NOT NULL DEFAULT \"\"',
    ] as $colonna => $definizione) {
        $lunghezza = (int)$pdo->query("SELECT CHARACTER_MAXIMUM_LENGTH lunghezza FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='{$c['name']}' AND TABLE_NAME='prodotti' AND COLUMN_NAME='$colonna'")->fetch()['lunghezza'];
        if ($lunghezza > 0 && $lunghezza < 255) {
            $pdo->exec("ALTER TABLE prodotti MODIFY $colonna $definizione");
            $messages[] = 'Aumentata dimensione ' . $colonna . ' prodotti.';
        }
    }

    // Migrazione: stato sincronizzazione automatica del Prontuario
    $hasSyncProntuario = $pdo->query("SELECT COUNT(*) c FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'sincronizzazioni_prontuario'")->fetch()['c'];
    if (!$hasSyncProntuario) {
        $pdo->exec("CREATE TABLE sincronizzazioni_prontuario (
            id TINYINT NOT NULL PRIMARY KEY,
            ultima_sync DATETIME NULL,
            stato VARCHAR(20) NOT NULL DEFAULT 'mai',
            righe_atc INT NOT NULL DEFAULT 0,
            righe_farmaci INT NOT NULL DEFAULT 0,
            collegamenti_atc INT NOT NULL DEFAULT 0,
            messaggio VARCHAR(255) NOT NULL DEFAULT '',
            updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("INSERT IGNORE INTO sincronizzazioni_prontuario (id, stato) VALUES (1, 'mai')");
        $messages[] = 'Aggiunta stato sincronizzazione Prontuario.';
    }

    // Migrazione: colonna attivo su utenti (install precedenti)
    $hasAttivo = $pdo->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'utenti' AND COLUMN_NAME = 'attivo'")->fetch()['c'];
    if (!$hasAttivo) {
        $pdo->exec('ALTER TABLE utenti ADD COLUMN attivo TINYINT NOT NULL DEFAULT 1');
        $messages[] = 'Aggiunta colonna utenti.attivo.';
    }
    foreach (['telefono' => "VARCHAR(40) NOT NULL DEFAULT ''", 'email' => "VARCHAR(120) NOT NULL DEFAULT ''"] as $col => $def) {
        $has = $pdo->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'utenti' AND COLUMN_NAME = '$col'")->fetch()['c'];
        if (!$has) {
            $pdo->exec("ALTER TABLE utenti ADD COLUMN $col $def");
            $messages[] = "Aggiunta colonna utenti.$col.";
        }
    }

    // Migrazione: ruolo superamministratore
    $roleType = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'utenti' AND COLUMN_NAME = 'ruolo'")->fetch()['COLUMN_TYPE'] ?? '';
    if (!str_contains($roleType, 'superadmin')) {
        $pdo->exec("ALTER TABLE utenti MODIFY ruolo ENUM('medico','segreteria','superadmin') NOT NULL");
        $messages[] = 'Aggiunto ruolo utenti.superadmin.';
    }

    // Migrazione: stati appuntamento (da_confermare, spostato) + rimandato_a
    $statoType = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'appuntamenti' AND COLUMN_NAME = 'stato'")->fetch()['COLUMN_TYPE'] ?? '';
    if (!str_contains($statoType, 'da_confermare')) {
        $pdo->exec("ALTER TABLE appuntamenti MODIFY stato ENUM('da_confermare','confermato','completato','annullato','spostato') NOT NULL DEFAULT 'confermato'");
        $messages[] = 'Estesi stati appuntamento (da_confermare, spostato).';
    }
    $hasRimandato = $pdo->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'appuntamenti' AND COLUMN_NAME = 'rimandato_a'")->fetch()['c'];
    if (!$hasRimandato) {
        $pdo->exec('ALTER TABLE appuntamenti ADD COLUMN rimandato_a VARCHAR(80) NULL');
        $messages[] = 'Aggiunta colonna appuntamenti.rimandato_a.';
    }
    $hasDataNascita = $pdo->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'pazienti' AND COLUMN_NAME = 'data_nascita'")->fetch()['c'];
    if (!$hasDataNascita) {
        $pdo->exec('ALTER TABLE pazienti ADD COLUMN data_nascita DATE NULL');
        $messages[] = 'Aggiunta colonna pazienti.data_nascita (differenziazione omonimi).';
    }
    $hasMedicoRif = $pdo->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'pazienti' AND COLUMN_NAME = 'medico_id'")->fetch()['c'];
    if (!$hasMedicoRif) {
        $pdo->exec('ALTER TABLE pazienti ADD COLUMN medico_id INT NULL, ADD INDEX idx_paz_medico (medico_id)');
        /* backfill: i pazienti già creati da un medico diventano a suo carico */
        $pdo->exec('UPDATE pazienti p JOIN utenti u ON u.id = p.created_by AND u.ruolo = "medico" SET p.medico_id = p.created_by WHERE p.medico_id IS NULL');
        $messages[] = 'Aggiunta colonna pazienti.medico_id (medico di riferimento) e assegnati i pazienti già creati dai medici.';
    }
    $hasAffido = $pdo->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'pazienti' AND COLUMN_NAME = 'affido_medico_id'")->fetch()['c'];
    if (!$hasAffido) {
        $pdo->exec('ALTER TABLE pazienti ADD COLUMN affido_medico_id INT NULL, ADD COLUMN affido_fine DATE NULL');
        $messages[] = 'Aggiunte colonne pazienti.affido_medico_id e affido_fine (affido temporaneo).';
    }
    foreach (['luogo' => "VARCHAR(80) NOT NULL DEFAULT ''", 'esami' => 'TEXT NULL'] as $col => $def) {
        $has = $pdo->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'ricette' AND COLUMN_NAME = '$col'")->fetch()['c'];
        if (!$has) {
            $pdo->exec("ALTER TABLE ricette ADD COLUMN $col $def AFTER data");
            $messages[] = "Aggiunta colonna ricette.$col.";
        }
    }

    $hasAudit = $pdo->query("SELECT COUNT(*) c FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'audit_log'")->fetch()['c'];
    if (!$hasAudit) {
        $pdo->exec("CREATE TABLE audit_log (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            utente_id INT NULL,
            username VARCHAR(50) NULL,
            azione VARCHAR(40) NOT NULL,
            entita VARCHAR(40) NOT NULL,
            entita_id INT NULL,
            dettagli TEXT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_audit_created (created_at),
            INDEX idx_audit_entity (entita, entita_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $messages[] = 'Aggiunto registro audit.';
    }

    $hasAccordi = $pdo->query("SELECT COUNT(*) c FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'accordi_medici'")->fetch()['c'];
    if (!$hasAccordi) {
        $pdo->exec("CREATE TABLE accordi_medici (
            id INT AUTO_INCREMENT PRIMARY KEY,
            medico_id INT NOT NULL,
            tipo ENUM('percentuale','fisso','misto') NOT NULL DEFAULT 'percentuale',
            percentuale DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            importo_fisso DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            data_inizio DATE NOT NULL,
            data_fine DATE NULL,
            note TEXT NULL,
            attivo TINYINT NOT NULL DEFAULT 1,
            created_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            INDEX idx_medico_periodo (medico_id, data_inizio, data_fine),
            FOREIGN KEY (medico_id) REFERENCES utenti(id),
            FOREIGN KEY (created_by) REFERENCES utenti(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $messages[] = 'Aggiunta tabella accordi commerciali medici.';
    }

    $hasCostiStudio = $pdo->query("SELECT COUNT(*) c FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'costi_studio'")->fetch()['c'];
    if (!$hasCostiStudio) {
        $pdo->exec("CREATE TABLE costi_studio (
            id INT AUTO_INCREMENT PRIMARY KEY,
            categoria VARCHAR(40) NOT NULL,
            importo DECIMAL(10,2) NOT NULL,
            data_inizio DATE NOT NULL,
            data_fine DATE NOT NULL,
            note TEXT NULL,
            created_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            INDEX idx_costi_periodo (data_inizio, data_fine),
            FOREIGN KEY (created_by) REFERENCES utenti(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $messages[] = 'Aggiunta tabella costi vivi dello studio.';
    }

    /* Moduli GDPR firmati generati dal gestionale (copie digitali in uploads/gdpr/) */
    $hasGdpr = $pdo->query("SELECT COUNT(*) c FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'moduli_gdpr'")->fetch()['c'];
    if (!$hasGdpr) {
        $pdo->exec("CREATE TABLE moduli_gdpr (
            id INT AUTO_INCREMENT PRIMARY KEY,
            paziente_id INT NOT NULL,
            file VARCHAR(120) NOT NULL,
            generato_da INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (paziente_id) REFERENCES pazienti(id) ON DELETE CASCADE,
            FOREIGN KEY (generato_da) REFERENCES utenti(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!is_dir(__DIR__ . '/uploads/gdpr')) @mkdir(__DIR__ . '/uploads/gdpr', 0777, true);
        $messages[] = 'Aggiunta tabella moduli GDPR.';
    }
    /* Colonne per la firma elettronica (presenti nella definizione corrente di schema.sql) */
    foreach ([
        ['firma_file', "VARCHAR(120) NULL"],
        ['consensi', "VARCHAR(8) NULL"],
        ['luogo', "VARCHAR(80) NULL"],
        ['firmato_at', "DATETIME NULL"],
        ['sha256', "CHAR(64) NULL"],
    ] as [$col, $def]) {
        $has = $pdo->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'moduli_gdpr' AND COLUMN_NAME = '$col'")->fetch()['c'];
        if (!$has) {
            $pdo->exec("ALTER TABLE moduli_gdpr ADD COLUMN $col $def");
            $messages[] = "Moduli GDPR: aggiunta colonna $col.";
        }
    }
    if (!is_dir(__DIR__ . '/uploads/gdpr/firme')) @mkdir(__DIR__ . '/uploads/gdpr/firme', 0777, true);

    $hasCosti = $pdo->query("SELECT COUNT(*) c FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$c['name']}' AND TABLE_NAME = 'costi_gestione_medici'")->fetch()['c'];
    if (!$hasCosti) {
        $pdo->exec("CREATE TABLE costi_gestione_medici (
            id INT AUTO_INCREMENT PRIMARY KEY,
            medico_id INT NOT NULL,
            periodo DATE NOT NULL,
            importo DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            note TEXT NULL,
            created_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_medico_periodo (medico_id, periodo),
            FOREIGN KEY (medico_id) REFERENCES utenti(id),
            FOREIGN KEY (created_by) REFERENCES utenti(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $messages[] = 'Aggiunta tabella costi gestione mensili per medico.';
    }

    // Migrazione: vieta la cancellazione diretta di appuntamenti con pagamenti.
    $constraint = $pdo->prepare(
        "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'pagamenti'
           AND COLUMN_NAME = 'appuntamento_id' AND REFERENCED_TABLE_NAME = 'appuntamenti'
         LIMIT 1");
    $constraint->execute([$c['name']]);
    $constraintName = $constraint->fetchColumn();
    if ($constraintName) {
        $deleteRule = $pdo->prepare(
            'SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = "pagamenti" AND CONSTRAINT_NAME = ?');
        $deleteRule->execute([$c['name'], $constraintName]);
        $rule = $deleteRule->fetchColumn();
        if ((string)$constraintName !== 'fk_pagamenti_appuntamento') {
            $pdo->exec("ALTER TABLE pagamenti DROP FOREIGN KEY `" . str_replace('`', '``', (string)$constraintName) . "`,
                        ADD CONSTRAINT `fk_pagamenti_appuntamento`
                        FOREIGN KEY (appuntamento_id) REFERENCES appuntamenti(id) ON DELETE RESTRICT");
            $messages[] = 'Protezione contabile pagamenti attivata (cancellazione appuntamento vietata).';
        } elseif (strtoupper((string)$rule) !== 'RESTRICT') {
            $pdo->exec("ALTER TABLE pagamenti DROP FOREIGN KEY `fk_pagamenti_appuntamento`,
                        ADD CONSTRAINT `fk_pagamenti_appuntamento`
                        FOREIGN KEY (appuntamento_id) REFERENCES appuntamenti(id) ON DELETE RESTRICT");
            $messages[] = 'Protezione contabile pagamenti attivata (cancellazione appuntamento vietata).';
        }
    }

    // 3) Specialita' — elenco completo dello studio polispecialistico.
    //    Idempotente e additivo: inserisce SOLO le specialità ancora mancanti
    //    (nome UNIQUE su tabella), senza toccare quelle già esistenti.
    //    Le prime 12 extra hanno colore e icona dedicati nel client (app.js).
    $specialita = [
        'Neurologia', 'Dermatologia', 'Ginecologia', 'Cardiologia', 'Ortopedia', 'Oculistica',
        'Pediatria', 'Otorinolaringoiatria', 'Medicina interna', 'Endocrinologia',
        'Urologia', 'Gastroenterologia', 'Psichiatria', 'Pneumologia',
        'Reumatologia', 'Chirurgia', 'Odontoiatria', 'Medicina del lavoro',
        // altre ambulatoriali tra le più richieste
        'Allergologia', 'Angiologia', 'Nefrologia', 'Geriatria',
        'Malattie infettive e tropicali', 'Medicina sportiva',
        'Medicina fisica e riabilitativa', 'Neuropsichiatria infantile',
    ];
    $ins = $pdo->prepare('INSERT IGNORE INTO specialita (nome) VALUES (?)');
    $nuove = [];
    foreach ($specialita as $s) {
        if ($ins->execute([$s]) && $ins->rowCount()) $nuove[] = $s;
    }
    $messages[] = $nuove
        ? 'Specialità aggiunte: ' . implode(', ', $nuove)
        : 'Specialità già tutte presenti: nessuna aggiunta necessaria';
    $specId = [];
    foreach ($pdo->query('SELECT id, nome FROM specialita') as $r) $specId[$r['nome']] = (int)$r['id'];

    // 4) Utenti iniziali con password generate una sola volta
    $generatedCredentials = [];
    if ($pdo->query('SELECT COUNT(*) c FROM utenti')->fetch()['c'] == 0) {
        $ins = $pdo->prepare('INSERT INTO utenti (username, password_hash, ruolo, nome_completo, specialita_id) VALUES (?,?,?,?,?)');
        $segreteriaPassword = bin2hex(random_bytes(10));
        $ins->execute(['segreteria', password_hash($segreteriaPassword, PASSWORD_DEFAULT), 'segreteria', 'Segreteria Studio', null]);
        $generatedCredentials['segreteria'] = $segreteriaPassword;
        $medici = [
            ['dr.rossi',  'Dr. Marco Rossi',    'Neurologia'],
            ['dr.ssa.bianchi', 'Dr.ssa Laura Bianchi', 'Dermatologia'],
            ['dr.verdi',  'Dr. Giulio Verdi',   'Ginecologia'],
        ];
        foreach ($medici as $m) {
            $password = bin2hex(random_bytes(10));
            $ins->execute([$m[0], password_hash($password, PASSWORD_DEFAULT), 'medico', $m[1], $specId[$m[2]]]);
            $generatedCredentials[$m[0]] = $password;
        }
        $messages[] = 'Utenti iniziali creati con password casuali. Salva ora le credenziali mostrate di seguito.';
    }

    // Account superamministratore per gestione accordi e contabilità.
    $st = $pdo->prepare('SELECT id FROM utenti WHERE username = ?');
    $st->execute([getenv('STUDIO_SUPERADMIN_USERNAME') ?: 'superadmin']);
    $superadminId = $st->fetchColumn();
    if (!$superadminId) {
        $superadminUsername = getenv('STUDIO_SUPERADMIN_USERNAME') ?: 'superadmin';
        $superadminPassword = getenv('STUDIO_SUPERADMIN_PASSWORD') ?: 'SuperAdmin2026!Studio';
        $ins = $pdo->prepare('INSERT INTO utenti (username, password_hash, ruolo, nome_completo, specialita_id, telefono, email, attivo) VALUES (?,?,"superadmin",?,?,"",?,1)');
        $ins->execute([$superadminUsername, password_hash($superadminPassword, PASSWORD_DEFAULT), 'Super Amministratore', null, '']);
        $generatedCredentials[$superadminUsername] = $superadminPassword;
        $messages[] = 'Creato utente superamministratore per accordi commerciali e contabilità.';
    }

    // 5) Prontuario farmaci
    if ($pdo->query('SELECT COUNT(*) c FROM prodotti')->fetch()['c'] == 0) {
        $farmaci = [
            ['Tachipirina', 'Paracetamolo'], ['Oki', 'Ketoprofene'], ['Brufen', 'Ibuprofene'],
            ['Augmentin', 'Amoxicillina + Ac. clavulanico'], ['Zinnat', 'Cefuroxima'],
            ['Cardiline', 'Lercanidipina'], ['Concor', 'Bisoprololo'], ['Lasix', 'Furosemide'],
            ['Coversyl', 'Perindopril'], ['Torvalipin', 'Atorvastatina'],
            ['Zoloft', 'Sertralina'], ['Cipralex', 'Escitalopram'], ['Xanax', 'Alprazolam'],
            ['Neurotop', 'Topiramato'], ['Tegretol', 'Carbamazepina'], ['Depakin', 'Acido valproico'],
            ['Timonil', 'Oxcarbazepina'], ['Aflodac', 'Esomeprazolo'], ['Omeprazolo generico', 'Omeprazolo'],
            ['Gaviscon', 'Algine e anticidi'], ['Diflucan', 'Fluconazolo'], ['Clotrimazolo AE', 'Clotrimazolo'],
            ['Fucidin', 'Acido fusidico'], ['Neoxide', 'Ossitetraciclina'], ['Cerottolo PEG', 'Macrogol'],
            ['Estradiolo gel', 'Estradiolo'], ['Ovestin', 'Estriolo'], ['Nuvaring', 'Anello vaginale combinato'],
            ['Xyzal', 'Levocetirizina'], ['Ventolin', 'Salbutamolo'],
        ];
        $ins = $pdo->prepare('INSERT IGNORE INTO prodotti (nome, principio_attivo) VALUES (?,?)');
        foreach ($farmaci as $f) $ins->execute($f);
        $messages[] = 'Prontuario farmaci caricato (' . count($farmaci) . ' prodotti).';
    }

    // 6) Pazienti di esempio
    if ($pdo->query('SELECT COUNT(*) c FROM pazienti')->fetch()['c'] == 0) {
        $ins = $pdo->prepare('INSERT INTO pazienti (specialita_id, nome, cognome, indirizzo, telefono) VALUES (?,?,?,?,?)');
        $esempi = [
            ['Neurologia', 'Anna', 'Conti', 'Via Roma 10, Napoli', '081 1234567'],
            ['Neurologia', 'Paolo', 'Esposito', 'Via Toledo 55, Napoli', '331 2233445'],
            ['Dermatologia', 'Maria', ' Russo', 'Corso Umberto 8, Napoli', '348 5566778'],
            ['Ginecologia', 'Sara', 'De Luca', 'Via Toledo 100, Napoli', '320 9988776'],
            ['Cardiologia', 'Luigi', 'Ferrara', 'Via A. Diaz 22, Napoli', '339 1122334'],
        ];
        foreach ($esempi as $e) $ins->execute([$specId[$e[0]], $e[1], trim($e[2]), $e[3], $e[4]]);
        $messages[] = 'Pazienti di esempio inseriti.';
    }

    $done = true;
} catch (Throwable $ex) {
    $done = false;
    $msg = $ex->getMessage();
    if (strpos($msg, '2002') !== false || stripos($msg, 'connection refused') !== false) {
        $msg = 'MySQL non è attivo (' . $c['host'] . ':' . $c['port'] . '). Apri il pannello XAMPP e premi Start su MySQL, poi ricarica questa pagina. Dettaglio tecnico: ' . $msg;
    }
    $messages[] = 'ERRORE: ' . $msg;
}
/* In CLI (es. da avvia_gestionale.sh): output di puro testo e codice di usita */
if (PHP_SAPI === 'cli') {
    foreach ($messages as $m) {
        echo ($done ? '✓ ' : (str_starts_with($m, 'ERRORE') ? '✗ ' : '• ')) . $m . PHP_EOL;
    }
    exit($done ? 0 : 1);
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<title>Installazione gestionale</title>
<style>
  body { font-family: system-ui, sans-serif; background:#f4f7fa; color:#1e2a36; max-width:720px; margin:40px auto; padding:0 16px; }
  h1 { color:#0b6e6e; }
  ul { background:#fff; border:1px solid #d6e2ea; border-radius:10px; padding:18px 18px 18px 40px; line-height:1.7; }
  .ok { color:#0b6e6e; font-weight:600; }
  .next { background:#fff; border-left:4px solid #0b6e6e; padding:12px 16px; border-radius:6px; }
  a { color:#0b6e6e; }
</style>
</head>
<body>
<h1>Installazione gestionale studio medico</h1>
<ul>
<?php foreach ($messages as $m): ?><li><?= htmlspecialchars($m) ?></li><?php endforeach; ?>
</ul>
<?php if ($done): ?>
  <p class="ok">Installazione completata.</p>
  <div class="next">
    <strong>Prossimi passi</strong>
    <ul>
      <li>Apri il gestionale: <a href="index.php">http://localhost/studi_medici/index.php</a></li>
      <?php if ($generatedCredentials): ?>
      <?php foreach ($generatedCredentials as $username => $password): ?>
      <li><b><?= htmlspecialchars($username) ?></b>: <code><?= htmlspecialchars($password) ?></code></li>
      <?php endforeach; ?>
      <?php endif; ?>
      <li>Disabilitare l'installer rimuovendo <code>STUDIO_INSTALL_ENABLED=1</code> dall'ambiente.</li>
    </ul>
  </div>
<?php endif; ?>
</body>
</html>

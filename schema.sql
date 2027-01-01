-- Schema gestionale studio medico polispecialistico (MySQL/MariaDB)
-- Eseguito automaticamente da install.php

CREATE TABLE IF NOT EXISTS specialita (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS utenti (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    ruolo ENUM('medico','segreteria','superadmin') NOT NULL,
    nome_completo VARCHAR(120) NOT NULL,
    specialita_id INT NULL,
    telefono VARCHAR(40) NOT NULL DEFAULT '',
    email VARCHAR(120) NOT NULL DEFAULT '',
    attivo TINYINT NOT NULL DEFAULT 1,
    FOREIGN KEY (specialita_id) REFERENCES specialita(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Fasce orarie: assegnazione della stanza a una specialità (ed eventualmente a un medico)
CREATE TABLE IF NOT EXISTS stanze_fasce (
    id INT AUTO_INCREMENT PRIMARY KEY,
    stanza TINYINT NOT NULL,
    giorno_settimana TINYINT NOT NULL,   -- 1=lunedì ... 7=domenica
    ora_inizio TIME NOT NULL,
    ora_fine TIME NOT NULL,
    specialita_id INT NULL,
    medico_id INT NULL,
    FOREIGN KEY (specialita_id) REFERENCES specialita(id),
    FOREIGN KEY (medico_id) REFERENCES utenti(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Indisponibilità eccezionali del medico (ferie, formazione…): nessuna prenotazione in quelle date
CREATE TABLE IF NOT EXISTS indisponibilita (
    id INT AUTO_INCREMENT PRIMARY KEY,
    medico_id INT NOT NULL,
    data_inizio DATE NOT NULL,
    data_fine DATE NOT NULL,
    motivo VARCHAR(200) NOT NULL DEFAULT '',
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (medico_id) REFERENCES utenti(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pazienti (
    id INT AUTO_INCREMENT PRIMARY KEY,
    specialita_id INT NOT NULL,
    nome VARCHAR(80) NOT NULL,
    cognome VARCHAR(80) NOT NULL,
    indirizzo VARCHAR(200) NOT NULL DEFAULT '',
    telefono VARCHAR(40) NOT NULL DEFAULT '',
    data_nascita DATE NULL,  -- differenziazione pazienti omonimi
    medico_id INT NULL,      -- medico di riferimento: solo lui vede il paziente come "a suo carico"
    affido_medico_id INT NULL, -- affido temporaneo: altro medico (anche di altra specialità) quando il titolare non è disponibile
    affido_fine DATE NULL,   -- scadenza dell'affido (vuoto = fino a revoca)
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_spec_cognome (specialita_id, cognome),
    INDEX idx_paz_medico (medico_id),
    FOREIGN KEY (specialita_id) REFERENCES specialita(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS prodotti (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(255) NOT NULL UNIQUE,
    principio_attivo VARCHAR(150) NOT NULL DEFAULT '',
    tipo VARCHAR(30) NOT NULL DEFAULT 'Farmaco',
    codice_aic VARCHAR(20) NOT NULL DEFAULT '',
    fascia VARCHAR(10) NOT NULL DEFAULT '',
    forma VARCHAR(100) NOT NULL DEFAULT '',
    confezione VARCHAR(255) NOT NULL DEFAULT '',
    ditta VARCHAR(255) NOT NULL DEFAULT '',
    atc VARCHAR(20) NOT NULL DEFAULT '',
    dati_origine JSON NULL,
    INDEX idx_prodotti_fascia (fascia),
    INDEX idx_prodotti_aic (codice_aic)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS anagrafica_atc (
    codice VARCHAR(20) NOT NULL PRIMARY KEY,
    descrizione VARCHAR(255) NOT NULL DEFAULT '',
    livello TINYINT NOT NULL DEFAULT 0,
    updated_at DATETIME NULL,
    INDEX idx_atc_descrizione (descrizione)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sincronizzazioni_prontuario (
    id TINYINT NOT NULL PRIMARY KEY,
    ultima_sync DATETIME NULL,
    stato VARCHAR(20) NOT NULL DEFAULT 'mai',
    righe_atc INT NOT NULL DEFAULT 0,
    righe_farmaci INT NOT NULL DEFAULT 0,
    collegamenti_atc INT NOT NULL DEFAULT 0,
    messaggio VARCHAR(255) NOT NULL DEFAULT '',
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO sincronizzazioni_prontuario (id, stato) VALUES (1, 'mai');

CREATE TABLE IF NOT EXISTS prodotto_atc (
    prodotto_id INT NOT NULL,
    codice_atc VARCHAR(20) NOT NULL,
    PRIMARY KEY (prodotto_id, codice_atc),
    INDEX idx_prodotto_atc_codice (codice_atc),
    FOREIGN KEY (prodotto_id) REFERENCES prodotti(id) ON DELETE CASCADE,
    FOREIGN KEY (codice_atc) REFERENCES anagrafica_atc(codice) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS appuntamenti (
    id INT AUTO_INCREMENT PRIMARY KEY,
    paziente_id INT NULL,
    medico_id INT NOT NULL,
    stanza TINYINT NOT NULL,
    data DATE NOT NULL,
    ora TIME NOT NULL,
    durata_min SMALLINT NOT NULL DEFAULT 30,
    motivo VARCHAR(200) NOT NULL DEFAULT '',
    stato ENUM('da_confermare','confermato','completato','annullato','spostato') NOT NULL DEFAULT 'confermato',
    rimandato_a VARCHAR(80) NULL,
    importo DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    pagato DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_data_stanza (data, stanza),
    FOREIGN KEY (paziente_id) REFERENCES pazienti(id) ON DELETE SET NULL,
    FOREIGN KEY (medico_id) REFERENCES utenti(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pagamenti (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appuntamento_id INT NOT NULL,
    importo DECIMAL(10,2) NOT NULL,
    data DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT NULL,
    FOREIGN KEY (appuntamento_id) REFERENCES appuntamenti(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ricette (
    id INT AUTO_INCREMENT PRIMARY KEY,
    paziente_id INT NOT NULL,
    medico_id INT NOT NULL,
    tipo ENUM('elettronica','cartacea') NOT NULL,
    data DATE NOT NULL,
    luogo VARCHAR(80) NOT NULL DEFAULT '',
    diagnosi TEXT NULL,
    esami TEXT NULL,
    note TEXT NULL,
    pdf_file VARCHAR(255) NULL,
    pdf_originale VARCHAR(255) NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_paz (paziente_id),
    FOREIGN KEY (paziente_id) REFERENCES pazienti(id),
    FOREIGN KEY (medico_id) REFERENCES utenti(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ricette_farmaci (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ricetta_id INT NOT NULL,
    prodotto VARCHAR(150) NOT NULL,
    dosaggio VARCHAR(100) NOT NULL DEFAULT '',
    quantita VARCHAR(50) NOT NULL DEFAULT '',
    istruzioni VARCHAR(255) NOT NULL DEFAULT '',
    FOREIGN KEY (ricetta_id) REFERENCES ricette(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Moduli prescrizione preformati (template personali del medico)
CREATE TABLE IF NOT EXISTS moduli (
    id INT AUTO_INCREMENT PRIMARY KEY,
    medico_id INT NOT NULL,
    nome VARCHAR(120) NOT NULL,
    luogo VARCHAR(80) NOT NULL DEFAULT '',
    diagnosi TEXT NULL,
    esami TEXT NULL,
    FOREIGN KEY (medico_id) REFERENCES utenti(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS moduli_farmaci (
    id INT AUTO_INCREMENT PRIMARY KEY,
    modulo_id INT NOT NULL,
    prodotto VARCHAR(150) NOT NULL,
    dosaggio VARCHAR(100) NOT NULL DEFAULT '',
    quantita VARCHAR(50) NOT NULL DEFAULT '',
    istruzioni VARCHAR(255) NOT NULL DEFAULT '',
    FOREIGN KEY (modulo_id) REFERENCES moduli(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS accordi_medici (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS costi_studio (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS costi_gestione_medici (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Moduli GDPR firmati generati dal gestionale (copie digitali in uploads/gdpr/)
CREATE TABLE IF NOT EXISTS moduli_gdpr (
    id INT AUTO_INCREMENT PRIMARY KEY,
    paziente_id INT NOT NULL,
    file VARCHAR(120) NOT NULL,
    firma_file VARCHAR(120) NULL,       -- JPEG della firma elettronica (uploads/gdpr/firme/)
    consensi VARCHAR(8) NULL,           -- stringa tipo '1010': consenso barrato per la sezione C
    luogo VARCHAR(80) NULL,
    firmato_at DATETIME NULL,
    sha256 CHAR(64) NULL,               -- impronta del PDF firmato (integrità)
    generato_da INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (paziente_id) REFERENCES pazienti(id) ON DELETE CASCADE,
    FOREIGN KEY (generato_da) REFERENCES utenti(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_log (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

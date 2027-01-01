# Gestionale Studio Medico Polispecialistico

Gestionale web PHP/MySQL per segreteria, medici e superamministratore. Include appuntamenti, pazienti, ricette, moduli preformati, pagamenti, GDPR, report commerciali, disponibilità delle stanze e prontuario integrato con dati ufficiali AIFA.

## Requisiti

- macOS, Linux o Windows
- PHP 8.2 o superiore
- XAMPP oppure PHP CLI con MySQL/MariaDB
- Apache/PHP con estensione `curl` e `pdo_mysql`
- MySQL/MariaDB sulla porta 3306

## Installazione

1. Posizionare il progetto nella directory web di XAMPP.
2. Avviare MySQL dal pannello XAMPP.
3. Configurare il database in `config.php` oppure con le variabili d'ambiente `STUDIO_DB_*`.
4. Avviare lo script di installazione o migrazione:

```bash
STUDIO_INSTALL_ENABLED=1 php install.php
```

5. Avviare il server:

macOS/Linux:

```bash
./avvia_gestionale.sh
```

Windows:

```bat
avvia_gestionale.bat
```

URL predefinito macOS/Linux: `http://127.0.0.1:8081/index.php`

La porta può essere modificata passando un argomento:

```bash
./avvia_gestionale.sh 8082
```

## Utenti

Il sistema prevede tre profili:

- `superadmin`: accordi commerciali, costi studio, report, contabilità e calendario in sola lettura.
- `segreteria`: anagrafica pazienti, medici, stanze, appuntamenti, ricette cartacee e contabilità.
- `medico`: agenda personale, pazienti della specialità, ricette elettroniche e moduli preformati.

Durante l'installazione il superamministratore può essere creato con le variabili d'ambiente:

- `STUDIO_SUPERADMIN_USERNAME`
- `STUDIO_SUPERADMIN_PASSWORD`

In assenza delle variabili viene usato l'utente `superadmin` con la password di default `SuperAdmin2026!Studio`. Cambiare la password alla prima configurazione in produzione.

## Configurazione database

Variabili supportate:

```text
STUDIO_DB_HOST
STUDIO_DB_PORT
STUDIO_DB_NAME
STUDIO_DB_USER
STUDIO_DB_PASS
```

Lo script `install.php` è idempotente e applica solamente migrazioni mancanti.

## Principali funzioni

- Calendario giornaliero e mensile per stanze, medici e appuntamenti.
- Prenotazione guidata con controllo fasce orarie, indisponibilità e conflitti.
- Ricette elettroniche e cartacee.
- Moduli prescrizione personali con autocompletamento dal Prontuario.
- Pagamenti parziali e saldo residuo.
- Firma elettronica modulistica GDPR.
- Report per visita, specialità, medico e intervallo date.
- Calcolo accordi commerciali e ripartizione costi dello studio.
- Prontuario con importazione, paginazione, ricerca AJAX e anagrafica ATC.

## Prontuario e dati AIFA

Il database conserva i prodotti in `prodotti`, i codici ATC in `anagrafica_atc` e le correlazioni in `prodotto_atc`.

La sincronizzazione ufficiale può essere avviata dal pulsante **Sincronizza AIFA** nel Prontuario oppure da terminale:

```bash
php sincronizza_prontuario.php
```

È possibile schedularla periodicamente in cron o Task Scheduler. La procedura scarica dati ufficiali AIFA, aggiorna ATC, Classi A/H, registri delle confezioni e collegamenti ATC ai prodotti.

È anche possibile importare manualmente un CSV dal pulsante **Importa CSV Ministero/AIFA**. Le intestazioni originali vengono conservate nel campo JSON `dati_origine`.

## Test

I test usano automaticamente un database separato `<nome_database>_test`, senza modificare il database live.

Eseguire:

```bash
php tests/run_tests.php
```

Per usare un database test personalizzato:

```bash
STUDIO_TEST_DB_NAME=studio_medico_test \
STUDIO_TEST_DB_HOST=127.0.0.1 \
STUDIO_TEST_DB_PORT=3306 \
STUDIO_TEST_DB_USER=root \
STUDIO_TEST_DB_PASS='' \
php tests/run_tests.php
```

Opzioni diagnostiche:

```bash
php tests/run_tests.php --stato
php tests/run_tests.php --pulizia
```

## Sicurezza

- Password archiviate con `password_hash()` e verifiche `password_verify()`.
- Protezione CSRF sulle richieste mutanti.
- Login e permessi verificati lato API.
- Blocchi nominativi MySQL durante la prenotazione simultanea.
- Superamministratore privo di permessi sugli appuntamenti clinici.
- Segreti e password database devono essere gestiti con variabili d'ambiente in produzione.

## Struttura

```text
api/                 Endpoint PHP JSON
client/css/          Fogli di stile
client/js/           Core JS, applicazione e Prontuario
lib/                 Database, autenticazione, utility e sincronizzazione
tests/               Suite end-to-end
uploads/             PDF ricette, firme GDPR e file temporanei
install.php          Installer e migrazioni
schema.sql           Schema MySQL
``` 

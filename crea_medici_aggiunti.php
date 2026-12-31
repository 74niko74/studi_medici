<?php
/**
 * crea_medici_aggiunti.php — crea un medico per ciascuna specialità aggiunta
 * all'elenco esteso (install.php), con username dr.<specialità> e password "medico".
 *
 * Uso (CLI, dalla cartella app/):   php crea_medici_aggiunti.php
 *
 * Idempotente: se lo username esiste già, la riga viene saltata.
 * Le credenziali di default vanno cambiate al primo accesso (tab Studio → Modifica medico).
 */
chdir(__DIR__);
$config = require __DIR__ . '/config.php';
$GLOBALS['config'] = $config;
require_once __DIR__ . '/lib/util.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';

$pdo = db();

/* [nome_specialità_riportata_in_DB, username, nome_completo] */
$medici = [
    ['Pediatria',                      'dr.pediatria',     'Dr. Pediatria'],
    ['Otorinolaringoiatria',           'dr.orl',           'Dr. Otorinolaringoiatria'],
    ['Medicina interna',               'dr.medinterna',    'Dr. Medicina interna'],
    ['Endocrinologia',                 'dr.endocrino',     'Dr. Endocrinologia'],
    ['Urologia',                       'dr.urologia',      'Dr. Urologia'],
    ['Gastroenterologia',              'dr.gastro',        'Dr. Gastroenterologia'],
    ['Psichiatria',                    'dr.psichiatria',   'Dr. Psichiatria'],
    ['Pneumologia',                    'dr.pneumo',        'Dr. Pneumologia'],
    ['Reumatologia',                   'dr.reuma',         'Dr. Reumatologia'],
    ['Chirurgia',                      'dr.chirurgia',     'Dr. Chirurgia'],
    ['Odontoiatria',                   'dr.odontoiatria',  'Dr. Odontoiatria'],
    ['Medicina del lavoro',            'dr.lavoro',        'Dr. Medicina del lavoro'],
    ['Allergologia',                   'dr.allergologia',  'Dr. Allergologia'],
    ['Angiologia',                     'dr.angiologia',    'Dr. Angiologia'],
    ['Nefrologia',                     'dr.nefrologia',    'Dr. Nefrologia'],
    ['Geriatria',                      'dr.geriatria',     'Dr. Geriatria'],
    ['Malattie infettive e tropicali', 'dr.infettive',     'Dr. Malattie infettive'],
    ['Medicina sportiva',              'dr.sport',         'Dr. Medicina sportiva'],
    ['Medicina fisica e riabilitativa','dr.riabilitativa', 'Dr. Riabilitazione'],
    ['Neuropsichiatria infantile',     'dr.npi',           'Dr. Neuropsichiatria infantile'],
];

$password = 'medico'; // 6 caratteri: rispetta il minimo richiesto da medico_create
$creati = $saltati = $nonTrovate = 0;

foreach ($medici as [$specNome, $username, $nomeCompleto]) {
    $st = $pdo->prepare('SELECT id FROM specialita WHERE nome = ?');
    $st->execute([$specNome]);
    $spec = $st->fetch();
    if (!$spec) { echo "✗ $specNome: specialità non trovata (esegui prima install.php)\n"; $nonTrovate++; continue; }

    $st = $pdo->prepare('SELECT COUNT(*) c FROM utenti WHERE username = ?');
    $st->execute([$username]);
    if ($st->fetch()['c']) { echo "• $username: già esistente, saltato\n"; $saltati++; continue; }

    $st = $pdo->prepare('INSERT INTO utenti (username, password_hash, ruolo, nome_completo, specialita_id, attivo) VALUES (?,?,"medico",?,?,1)');
    $st->execute([$username, password_hash($password, PASSWORD_DEFAULT), $nomeCompleto, (int)$spec['id']]);
    $id = (int)$pdo->lastInsertId();
    audit_log('create', 'medico', $id, ['username' => $username, 'specialita_id' => (int)$spec['id'], 'via' => 'script_cli']);
    echo "✓ $username → $nomeCompleto ($specNome) — password: $password\n";
    $creati++;
}

echo "\nRiepilogo: $creati creati, $saltati già presenti, $nonTrovate specialità mancanti.\n";
echo "Sicurezza: cambia la password 'medico' al primo accesso di ciascun medico.\n";

<?php
/** Report mensile commerciale per singolo medico */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$u = require_superadmin();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? input_post()['action'] ?? '';
$pdo = db();

function periodo_date(?string $da, ?string $a): ?array {
    $da = valid_date($da);
    $a = valid_date($a);
    if (!$da || !$a || $a < $da) return null;
    return [$da, $a];
}

function accordo_vigente(array $accordi, string $data): ?array {
    foreach ($accordi as $accordo) {
        if ($accordo['data_inizio'] <= $data
            && (!$accordo['data_fine'] || $accordo['data_fine'] >= $data)) {
            return $accordo;
        }
    }
    return null;
}

function calcola_report(PDO $pdo, int $medicoId, string $da, string $a): array {
    $periodo = periodo_date($da, $a);
    if (!$periodo) fail('Periodo date non valido', 400);
    [$da, $a] = $periodo;

    $st = $pdo->prepare(
        'SELECT m.id, m.nome_completo, s.nome AS specialita
         FROM utenti m LEFT JOIN specialita s ON s.id=m.specialita_id
         WHERE m.id=? AND m.ruolo="medico"');
    $st->execute([$medicoId]);
    $medico = $st->fetch();
    if (!$medico) fail('Medico non trovato', 404);

    $st = $pdo->prepare(
        'SELECT categoria, importo, data_inizio, data_fine, note
         FROM costi_studio
         WHERE data_fine >= ? AND data_inizio <= ?
         ORDER BY data_inizio, categoria');
    $st->execute([$da, $a]);
    $costiStudio = $st->fetchAll();

    $costiTotali = 0.0;
    $costiDettaglio = [];
    foreach ($costiStudio as $costo) {
        $inizioCosto = max($da, $costo['data_inizio']);
        $fineCosto = min($a, $costo['data_fine']);
        $giorniCosto = (int)(new DateTime($costo['data_inizio']))->diff(new DateTime($costo['data_fine']))->format('%a') + 1;
        $giorniSovrapposti = (int)(new DateTime($inizioCosto))->diff(new DateTime($fineCosto))->format('%a') + 1;
        $quotaPeriodo = $giorniCosto > 0
            ? round((float)$costo['importo'] * $giorniSovrapposti / $giorniCosto, 2)
            : 0.0;
        $costiTotali += $quotaPeriodo;
        $costiDettaglio[] = [
            'categoria' => $costo['categoria'],
            'importo_totale' => (float)$costo['importo'],
            'importo_periodo' => $quotaPeriodo,
            'data_inizio' => $costo['data_inizio'],
            'data_fine' => $costo['data_fine'],
            'note' => $costo['note'],
        ];
    }

    $st = $pdo->prepare(
        'SELECT a.id, a.data, a.ora, a.durata_min, a.stato, a.motivo, a.importo, a.pagato,
                p.nome AS paz_nome, p.cognome AS paz_cognome,
                a.stanza
         FROM appuntamenti a
         LEFT JOIN pazienti p ON p.id=a.paziente_id
         WHERE a.medico_id=? AND a.data BETWEEN ? AND ?
           AND a.stato NOT IN ("annullato","spostato")
         ORDER BY a.data, a.ora');
    $st->execute([$medicoId, $da, $a]);
    $appuntamenti = $st->fetchAll();

    $st = $pdo->prepare(
        'SELECT tipo, percentuale, importo_fisso, data_inizio, data_fine
         FROM accordi_medici
         WHERE medico_id=? AND attivo=1
           AND data_inizio<=? AND (data_fine IS NULL OR data_fine>=?)
         ORDER BY data_inizio DESC, id DESC');
    $st->execute([$medicoId, $a, $da]);
    $accordi = $st->fetchAll();

    $fatturato = 0.0;
    $incassato = 0.0;
    $insoluto = 0.0;
    $quotaMedicoIncassi = 0.0;
    $quotaMedicoFatturato = 0.0;
    $righe = [];
    $oreMedico = 0.0;

    foreach ($appuntamenti as $app) {
        $oreMedico += (float)$app['durata_min'] / 60;
        $importo = round((float)$app['importo'], 2);
        $pagato = round((float)$app['pagato'], 2);
        $residuo = round(max(0, $importo - $pagato), 2);
        $accordo = accordo_vigente($accordi, $app['data']);

        $tipo = $accordo['tipo'] ?? 'percentuale';
        $percentuale = round((float)($accordo['percentuale'] ?? 0), 2);
        $fisso = round((float)($accordo['importo_fisso'] ?? 0), 2);

        $quotaVisitafatt = 0.0;
        $quotaVisitaincassi = 0.0;
        if ($tipo === 'percentuale') {
            $quotaVisitafatt = round($importo * $percentuale / 100, 2);
            $quotaVisitaincassi = round($pagato * $percentuale / 100, 2);
        } elseif ($tipo === 'fisso') {
            $quotaVisitafatt = 0.0;
            $quotaVisitaincassi = 0.0;
        } else {
            $quotaVisitafatt = round($importo * $percentuale / 100, 2);
            $quotaVisitaincassi = round($pagato * $percentuale / 100, 2);
        }

        $fatturato += $importo;
        $incassato += $pagato;
        $insoluto += $residuo;
        $quotaMedicoFatturato += $quotaVisitafatt;
        $quotaMedicoIncassi += $quotaVisitaincassi;

        $righe[] = [
            'id' => (int)$app['id'],
            'data' => $app['data'],
            'ora' => $app['ora'],
            'stanza' => (int)$app['stanza'],
            'stato' => $app['stato'],
            'motivo' => $app['motivo'],
            'paziente' => trim(($app['paz_cognome'] ?? '') . ' ' . ($app['paz_nome'] ?? '')),
            'ore_visita' => round((float)$app['durata_min'] / 60, 2),
            'importo' => $importo,
            'pagato' => $pagato,
            'residuo' => $residuo,
            'accordo_tipo' => $tipo,
            'percentuale' => $percentuale,
            'importo_fisso' => $fisso,
            'quota_medico_fatturato' => $quotaVisitafatt,
            'quota_medico_incassi' => $quotaVisitaincassi,
        ];
    }

    $accordoMensile = accordo_vigente($accordi, $a);
    $tipoMensile = $accordoMensile['tipo'] ?? '';
    $fissoMensile = $tipoMensile === 'fisso' || $tipoMensile === 'misto'
        ? round((float)($accordoMensile['importo_fisso'] ?? 0), 2)
        : 0.0;
    $quotaMedicoIncassi += $fissoMensile;
    $quotaMedicoFatturato += $fissoMensile;

    $st = $pdo->prepare(
        'SELECT COALESCE(SUM(durata_min),0) minuti
         FROM appuntamenti
         WHERE medico_id IN (SELECT id FROM utenti WHERE ruolo="medico")
           AND data BETWEEN ? AND ?
           AND stato NOT IN ("annullato","spostato")');
    $st->execute([$da, $a]);
    $oreTotali = round((float)$st->fetch()['minuti'] / 60, 2);
    $oreMedico = round($oreMedico, 2);
    $quotaOre = $oreTotali > 0 ? $oreMedico / $oreTotali : 0.0;
    $costiRipartiti = round($costiTotali * $quotaOre, 2);
    $margineStudio = round($incassato - $quotaMedicoIncassi - $costiRipartiti, 2);

    return [
        'medico' => $medico,
        'periodo_ore' => [
            'ore_medico' => $oreMedico,
            'ore_studio_totali' => $oreTotali,
            'percentuale_ore' => round($quotaOre * 100, 2),
        ],
        'periodo' => ['da' => $da, 'a' => $a],
        'spese_gestione' => $costiRipartiti,
        'costi_studio' => $costiDettaglio,
        'totali' => [
            'appuntamenti' => count($righe),
            'fatturato' => round($fatturato, 2),
            'incassato' => round($incassato, 2),
            'insoluto' => round($insoluto, 2),
            'quota_medico_fatturato' => round($quotaMedicoFatturato, 2),
            'quota_medico_incassi' => round($quotaMedicoIncassi, 2),
            'costi_studio_totali' => round($costiTotali, 2),
            'costi_studio_ripartiti' => $costiRipartiti,
            'spese_gestione' => $costiRipartiti,
            'margine_studio' => $margineStudio,
        ],
        'appuntamenti' => $righe,
    ];
}

if ($method === 'GET' && $action === 'report') {
    $medicoId = (int)($_GET['medico_id'] ?? 0);
    $da = $_GET['da'] ?? '';
    $a = $_GET['a'] ?? '';
    if (!$medicoId) fail('Seleziona il medico');
    ok(['report' => calcola_report($pdo, $medicoId, $da, $a)]);
}

if ($method === 'POST' && $action === 'generate') {
    $b = input_post();
    $medicoId = int_field($b, 'medico_id') ?: 0;
    $da = str_field($b, 'da');
    $a = str_field($b, 'a');
    if (!$medicoId) fail('Seleziona il medico');
    $periodo = periodo_date($da, $a);
    if (!$periodo) fail('Periodo date non valido');

    $st = $pdo->prepare('SELECT COUNT(*) c FROM utenti WHERE id=? AND ruolo="medico"');
    $st->execute([$medicoId]);
    if (!(int)$st->fetch()['c']) fail('Medico non valido');

    audit_log('generate', 'report_medico', $medicoId, ['da' => $periodo[0], 'a' => $periodo[1]]);

    ok(['report' => calcola_report($pdo, $medicoId, $periodo[0], $periodo[1])]);
}

fail('Azione non valida', 404);

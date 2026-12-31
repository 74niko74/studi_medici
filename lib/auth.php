<?php
/** Sessione e permessi */

function auth_start(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
        session_set_cookie_params([
            'httponly' => true,
            'secure' => $https,
            'samesite' => 'Lax',
            'path' => '/',
        ]);
        session_start();
    }
}

function current_user(): ?array {
    auth_start();
    if (empty($_SESSION['uid'])) return null;
    $u = $_SESSION['utente'] ?? null;
    if (!$u) return null;
    $st = db()->prepare('SELECT attivo FROM utenti WHERE id = ?');
    $st->execute([(int)$u['id']]);
    $row = $st->fetch();
    if (!$row || !(int)$row['attivo']) {
        $_SESSION = [];
        return null;
    }
    return $u;
}

function require_login(): array {
    $u = current_user();
    if (!$u) fail('Non autenticato', 401);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') require_csrf();
    return $u;
}

/** Solo segreteria */
function require_segreteria(): array {
    $u = require_login();
    if ($u['ruolo'] !== 'segreteria') fail('Operazione riservata alla segreteria', 403);
    return $u;
}

/** Superamministratore: gestisce accordi commerciali e strumenti contabili. */
function require_superadmin(): array {
    $u = require_login();
    if ($u['ruolo'] !== 'superadmin') fail('Operazione riservata al superamministratore', 403);
    return $u;
}

/** Accesso contabile riservato a segreteria e superamministratore. */
function require_contabile(): array {
    $u = require_login();
    if (!in_array($u['ruolo'], ['segreteria', 'superadmin'], true)) {
        fail('Operazione riservata alla segreteria o al superamministratore', 403);
    }
    return $u;
}

/**
 * Utente medico attivo: recupera la specialita' aggiornata dal DB.
 */
function user_specialita_id(array $u): ?int {
    if ($u['ruolo'] !== 'medico') return null;
    $row = db()->query('SELECT specialita_id FROM utenti WHERE id = ' . (int)$u['id'])->fetch();
    return $row ? ($row['specialita_id'] ? (int)$row['specialita_id'] : null) : null;
}

/** Il medico è sempre vincolato alla propria specialità; la segreteria sceglie liberamente */
function filtro_specialita(array $u): ?int {
    return $u['ruolo'] === 'medico' ? user_specialita_id($u) : null;
}

/** Verifica che l'utente possa accedere al paziente:
 *  il medico SOLO ai pazienti a suo carico (medico_id = suo id),
 *  anche se un collega della stessa specialità li ha inseriti; la segreteria a tutti. */
function assert_paziente_access(array $u, int $paziente_id): array {
    $st = db()->prepare('SELECT * FROM pazienti WHERE id = ?');
    $st->execute([$paziente_id]);
    $p = $st->fetch();
    if (!$p) fail('Paziente non trovato', 404);
    if ($u['ruolo'] === 'medico') {
        $proprio = (int)($p['medico_id'] ?? 0) === (int)$u['id'];
        $inAffido = (int)($p['affido_medico_id'] ?? 0) === (int)$u['id']
            && (!$p['affido_fine'] || $p['affido_fine'] >= date('Y-m-d'));
        if (!$proprio && !$inAffido) {
            fail('Accesso consentito solo ai pazienti a tuo carico o in affido temporaneo a te', 403);
        }
    }
    return $p;
}

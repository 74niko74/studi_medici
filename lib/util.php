<?php
/** Helpers comuni per le API (risposte JSON, input) */

function json_out($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(string $msg, int $status = 400, array $extra = []): void {
    json_out(array_merge(['ok' => false, 'error' => $msg], $extra), $status);
}

function ok($data = []) { json_out(array_merge(['ok' => true], $data)); }

/** Crea e valida il token CSRF della sessione. */
function csrf_token(): string {
    auth_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function require_csrf(): void {
    auth_start();
    $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$header || !hash_equals($_SESSION['csrf_token'] ?? '', $header)) {
        fail('Token di sicurezza mancante o non valido', 403);
    }
}

/** Registro audit senza interrompere l'operazione se il log non può essere scritto. */
function audit_log(string $azione, string $entita, ?int $entita_id = null, array $dettagli = []): void {
    $u = current_user();
    try {
        $st = db()->prepare(
            'INSERT INTO audit_log (utente_id, username, azione, entita, entita_id, dettagli, ip)
             VALUES (?,?,?,?,?,?,?)');
        $st->execute([
            $u['id'] ?? null,
            $u['username'] ?? null,
            $azione,
            $entita,
            $entita_id,
            $dettagli ? json_encode($dettagli, JSON_UNESCAPED_UNICODE) : null,
            substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        ]);
    } catch (Throwable $e) {
        error_log('Audit log: ' . $e->getMessage());
    }
}

/** Body JSON della richiesta */
function json_body(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}

function input_post(): array {
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ct, 'application/json') !== false) return json_body();
    return $_POST;
}

function str_field(array $src, string $key, string $default = ''): string {
    return trim((string)($src[$key] ?? $default));
}

function valida_farmaci_prontuario(PDO $pdo, array $farmaci): array {
    $validi = [];
    foreach ($farmaci as $farmaco) {
        $prodotto = trim((string)($farmaco['prodotto'] ?? ''));
        if ($prodotto === '') continue;
        $st = $pdo->prepare('SELECT COUNT(*) c FROM prodotti WHERE LOWER(nome)=LOWER(?)');
        $st->execute([$prodotto]);
        if (!(int)$st->fetch()['c']) {
            fail('Prodotto non presente nel Prontuario: ' . $prodotto);
        }
        $validi[] = $farmaco;
    }
    return $validi;
}

function int_field(array $src, string $key, ?int $default = null): ?int {
    $v = $src[$key] ?? null;
    if ($v === null || $v === '') return $default;
    return (int)$v;
}

/** data YYYY-MM-DD valida */
function valid_date(?string $d): ?string {
    if (!$d) return null;
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    if (!$dt || $dt->format('Y-m-d') !== $d) return null;
    return $d;
}

/** ora HH:MM valida */
function valid_time(?string $t): ?string {
    if (!$t || !preg_match('/^\d{2}:\d{2}/', $t)) return null;
    return substr($t, 0, 5);
}

/* ---------- Gestione cartella upload (cross-platform) ----------
 * Su macOS Apache gira come utente "daemon", su Windows come servizio locale:
 * i file creati dal web server appartengono a quell'utente e all'utente della
 * postazione diventano non modificabili. Questa funzione centralizza la
 * scrittura: crea la cartella con permessi massimi, salva il file e lo rende
 * scrivibile da tutti (chmod 0666: su Windows è ignorato, nessun danno).
 */
function uploads_dir(string $sub = ''): string {
    $base = $GLOBALS['config']['app']['uploads_dir'];
    $dir = $sub ? $base . '/' . trim($sub, '/') : $base;
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
        // rendi aperte anche le cartelle intermedie appena create
        foreach (['', $sub] as $piece) {
            $p = $base . ($piece ? '/' . trim($piece, '/') : '');
            if (is_dir($p)) @chmod($p, 0777);
        }
    } elseif (substr(sprintf('%o', fileperms($dir)), -3) !== '777') {
        @chmod($dir, 0777); // autocorrezione: cartelle create in passato con permessi stretti
    }
    return $dir;
}

/** Scrive un file dentro uploads/$sub e lo rende scrivibile a tutti. Ritorna il percorso completo o false. */
function salva_upload(string $sub, string $nome, string $contenuto) {
    $path = uploads_dir($sub) . '/' . $nome;
    if (@file_put_contents($path, $contenuto) === false) return false;
    @chmod($path, 0666);
    return $path;
}

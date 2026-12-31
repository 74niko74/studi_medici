<?php
/** Login / logout / utente corrente */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? input_post()['action'] ?? '';

if ($method === 'POST' && $action === 'login') {
    $b = input_post();
    $username = str_field($b, 'username');
    $password = (string)($b['password'] ?? '');
    if ($username === '' || $password === '') fail('Inserisci username e password');

    $st = db()->prepare(
        'SELECT u.id, u.username, u.password_hash, u.ruolo, u.nome_completo, u.specialita_id, u.attivo, s.nome AS specialita
         FROM utenti u LEFT JOIN specialita s ON s.id = u.specialita_id
         WHERE u.username = ?');
    $st->execute([$username]);
    $u = $st->fetch();
    if (!$u || !password_verify($password, $u['password_hash'])) {
        fail('Credenziali non valide', 401);
    }
    if (!(int)$u['attivo']) fail('Account disattivato', 403);
    auth_start();
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['utente'] = [
        'id'            => (int)$u['id'],
        'username'      => $u['username'],
        'ruolo'         => $u['ruolo'],
        'nome_completo' => $u['nome_completo'],
        'specialita_id' => $u['specialita_id'] ? (int)$u['specialita_id'] : null,
        'specialita'    => $u['specialita'],
    ];
    $csrf = csrf_token();
    audit_log('login', 'utente', (int)$u['id']);
    ok(['utente' => $_SESSION['utente'], 'csrf_token' => $csrf]);
}

if ($method === 'POST' && $action === 'logout') {
    require_csrf();
    auth_start();
    audit_log('logout', 'utente', (int)($_SESSION['uid'] ?? 0));
    $_SESSION = [];
    session_destroy();
    ok();
}

if ($method === 'GET' && $action === 'me') {
    $u = current_user();
    if ($u) ok(['utente' => $u, 'csrf_token' => csrf_token()]);
    fail('Non autenticato', 401);
}

fail('Azione non valida', 404);

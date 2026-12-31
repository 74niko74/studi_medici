<?php
/** Autocomplete prodotti (prontuario farmaci) */
require_once __DIR__ . '/../lib/util.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

require_login();
$q = trim($_GET['q'] ?? '');
$limit = max(1, min(500, (int)($_GET['limit'] ?? 20)));
$st = db()->prepare(
    'SELECT nome, principio_attivo FROM prodotti
     WHERE nome LIKE ? OR principio_attivo LIKE ?
     ORDER BY nome LIMIT ' . $limit);
$st->execute(['%' . $q . '%', '%' . $q . '%']);
ok(['prodotti' => $st->fetchAll()]);

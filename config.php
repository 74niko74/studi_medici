<?php
/**
 * Configurazione gestionale studio medico polispecialistico.
 * In produzione impostare STUDIO_DB_* nell'ambiente e non usare l'utente root.
 */
return [
    'db' => [
        'host'    => getenv('STUDIO_DB_HOST') ?: '127.0.0.1',
        'port'    => (int)(getenv('STUDIO_DB_PORT') ?: 3306),
        'name'    => getenv('STUDIO_DB_NAME') ?: 'studio_medico',
        'user'    => getenv('STUDIO_DB_USER') ?: 'root',
        'pass'    => getenv('STUDIO_DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'uploads_dir' => __DIR__ . '/uploads',
        'max_pdf_mb'  => 10,
    ],
];

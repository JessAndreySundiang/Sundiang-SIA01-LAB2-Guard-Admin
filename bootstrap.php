<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
if (database_driver() === 'pgsql') {
    require __DIR__ . '/deploy/DatabaseSessionHandler.php';
    session_set_save_handler(new DatabaseSessionHandler($pdo), true);
}
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

start_session();

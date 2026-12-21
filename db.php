<?php
declare(strict_types=1);

/**
 * Return an environment value, treating unset or empty variables as null.
 */
function env_string(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
}

/**
 * Return the configured database driver: "mysql" by default, or "pgsql" on Vercel.
 */
function database_driver(): string
{
    return strtolower(env_string('DB_DRIVER', 'mysql') ?? 'mysql') === 'pgsql' ? 'pgsql' : 'mysql';
}

/**
 * Open the database with PDO, enable error mode, and apply the schema.
 * Local MySQL/MariaDB settings come from DB_* variables with local defaults;
 * the Vercel deployment uses DB_DRIVER=pgsql and the DATABASE_URL/PG* variables.
 */
function open_database(): PDO
{
    if (database_driver() === 'pgsql') {
        return open_postgres_database();
    }

    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_NAME') ?: 'sia01_admin';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') ?: '';

    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
        $user,
        $pass
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec((string) file_get_contents(__DIR__ . '/schema.sql'));
    return $pdo;
}

/**
 * Open the PostgreSQL database used by the Vercel deployment and apply its schema.
 */
function open_postgres_database(): PDO
{
    $url = env_string('DATABASE_URL_UNPOOLED')
        ?? env_string('POSTGRES_URL_NON_POOLING')
        ?? env_string('DATABASE_URL')
        ?? env_string('POSTGRES_URL');
    $parts = $url !== null ? parse_url($url) : false;
    if (!is_array($parts)) {
        $parts = [];
    }

    $host = env_string('DB_HOST') ?? env_string('PGHOST') ?? (string) ($parts['host'] ?? '127.0.0.1');
    $port = env_string('DB_PORT') ?? env_string('PGPORT') ?? (string) ($parts['port'] ?? '5432');
    $name = env_string('DB_NAME') ?? env_string('PGDATABASE') ?? ltrim((string) ($parts['path'] ?? '/sia01_admin'), '/');
    $user = env_string('DB_USER') ?? env_string('PGUSER') ?? (isset($parts['user']) ? rawurldecode((string) $parts['user']) : 'postgres');
    $pass = env_string('DB_PASS')
        ?? env_string('PGPASSWORD')
        ?? (isset($parts['pass']) ? rawurldecode((string) $parts['pass']) : '');

    parse_str((string) ($parts['query'] ?? ''), $query);
    $sslmode = env_string('DB_SSLMODE') ?? (isset($query['sslmode']) && is_string($query['sslmode']) ? $query['sslmode'] : 'require');

    $pdo = new PDO(
        "pgsql:host={$host};port={$port};dbname={$name};sslmode={$sslmode};connect_timeout=10",
        $user,
        $pass
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec((string) file_get_contents(__DIR__ . '/deploy/schema.pgsql.sql'));
    return $pdo;
}

$pdo = open_database();

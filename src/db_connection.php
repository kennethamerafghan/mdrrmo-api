<?php

if (!function_exists('getDatabaseConnection')) {
    function getDatabaseConnection(): PDO
    {
        static $pdo = null;

        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $databaseUrl = getenv('DATABASE_URL');

        if (!$databaseUrl) {
            throw new RuntimeException('DATABASE_URL is not configured.');
        }

        $db = parse_url($databaseUrl);

        if ($db === false) {
            throw new RuntimeException('Invalid DATABASE_URL.');
        }

        $host = $db['host'] ?? '';
        $port = $db['port'] ?? 5432;
        $user = isset($db['user']) ? urldecode($db['user']) : '';
        $pass = isset($db['pass']) ? urldecode($db['pass']) : '';
        $name = isset($db['path'])
            ? ltrim($db['path'], '/')
            : '';

        if (!$host || !$user || !$name) {
            throw new RuntimeException('Incomplete database connection details.');
        }

        $sslmode = getenv('PGSSLMODE') ?: 'require';

        $dsn = "pgsql:host={$host};port={$port};dbname={$name};sslmode={$sslmode}";

        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 10,
        ]);

        return $pdo;
    }
}

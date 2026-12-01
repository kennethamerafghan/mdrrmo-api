
<?php

declare(strict_types=1);

if (!function_exists('getDatabaseConnection')) {

    function getDatabaseConnection(): PDO
    {
        static $pdo = null;

        // Reuse the existing connection
        if ($pdo instanceof PDO) {
            return $pdo;
        }

        // Get the database URL from Render environment variables
        $databaseUrl = getenv('DATABASE_URL');

        if (!$databaseUrl) {
            error_log('MDRRMO ERROR: DATABASE_URL is not configured.');
            throw new RuntimeException('Database configuration is missing.');
        }

        // Parse the database URL
        $db = parse_url($databaseUrl);

        if (
            $db === false ||
            empty($db['host']) ||
            empty($db['user']) ||
            !isset($db['pass']) ||
            empty($db['path']) ||
            $db['path'] === '/'
        ) {
            error_log('MDRRMO ERROR: Invalid DATABASE_URL format.');
            throw new RuntimeException('Invalid database configuration.');
        }

        $host = $db['host'];
        $port = (int) ($db['port'] ?? 5432);

        $username = rawurldecode($db['user']);
        $password = rawurldecode($db['pass']);
        $database = rawurldecode(ltrim($db['path'], '/'));

        // Read PostgreSQL SSL settings
        $query = [];
        parse_str($db['query'] ?? '', $query);

        $sslmode = $query['sslmode'] ?? getenv('PGSSLMODE') ?: 'require';

        $allowedSslModes = [
            'disable',
            'allow',
            'prefer',
            'require',
            'verify-ca',
            'verify-full'
        ];

        if (!in_array($sslmode, $allowedSslModes, true)) {
            $sslmode = 'require';
        }

        // Build PostgreSQL connection
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $host,
            $port,
            $database,
            $sslmode
        );

        try {

            $pdo = new PDO(
                $dsn,
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 10
                ]
            );

            error_log('MDRRMO: PostgreSQL database connection successful.');

            return $pdo;

        } catch (PDOException $e) {

            error_log(
                'MDRRMO PostgreSQL connection failed: ' . $e->getMessage()
            );

            throw new RuntimeException(
                'Database connection failed.',
                0,
                $e
            );
        }
    }
}

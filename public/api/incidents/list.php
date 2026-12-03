
<?php

// MDRRMO Incident List API

header('Content-Type: application/json; charset=utf-8');

// CORS CONFIGURATION
$allowedOrigins = [
    'https://mdrrmo-constituents-o2lq.hatchable.site',
    'https://mdrrmo-emergency-uyf0.hatchable.site',
    'https://mdrrmo-command-erf0.hatchable.site'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $origin");
}

header('Vary: Origin');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Keep your existing database and incident-list code below.
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');

    mdrrmoIncidentListResponse(405, [
        'success' => false,
        'message' => 'Use GET to retrieve incidents.'
    ]);
}

try {
    $databaseFile = dirname(__DIR__, 3) . '/src/db_connection.php';

    if (!is_file($databaseFile) || !is_readable($databaseFile)) {
        throw new RuntimeException('Database helper not found.');
    }

    require_once $databaseFile;

    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {
        throw new RuntimeException('Invalid database connection.');
    }

    $sql = "
        SELECT
            incident_id,
            emergency_type,
            description,
            persons_affected,
            latitude,
            longitude,
            gps_accuracy,
            status,
            reported_at,
            CASE
                WHEN photo_data IS NOT NULL THEN TRUE
                ELSE FALSE
            END AS has_photo
        FROM public.emergency_incidents
        WHERE 1 = 1
    ";

    $params = [];

    if (!empty($_GET['status'])) {
        $sql .= ' AND LOWER(status) = LOWER(:status)';
        $params['status'] = trim((string)$_GET['status']);
    }

    if (!empty($_GET['type'])) {
        $sql .= ' AND LOWER(emergency_type) = LOWER(:type)';
        $params['type'] = trim((string)$_GET['type']);
    }

    $requestedLimit = filter_input(
        INPUT_GET,
        'limit',
        FILTER_VALIDATE_INT
    );

    if ($requestedLimit === false || $requestedLimit === null) {
        $requestedLimit = 100;
    }

    $limit = max(1, min(500, $requestedLimit));

    $sql .= "
        ORDER BY reported_at DESC NULLS LAST, incident_id DESC
        LIMIT " . $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $scheme = (
        !empty($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    ) ? 'https://' : 'http://';

    $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? '');

    foreach ($incidents as &$incident) {
        $incident['incident_id'] = (int)$incident['incident_id'];
        $incident['persons_affected'] = (int)$incident['persons_affected'];

        foreach (['latitude', 'longitude', 'gps_accuracy'] as $field) {
            if ($incident[$field] !== null) {
                $incident[$field] = (float)$incident[$field];
            }
        }

        $hasPhoto = in_array(
            $incident['has_photo'],
            [true, 1, '1', 't', 'true'],
            true
        );

        $incident['has_photo'] = $hasPhoto;

        $incident['photo_url'] = $hasPhoto
            ? $baseUrl . '/api/incidents/photo.php?id=' . $incident['incident_id']
            : null;

        unset($incident['has_photo']);
    }

    unset($incident);

    mdrrmoIncidentListResponse(200, [
        'success' => true,
        'message' => 'Emergency reports retrieved successfully.',
        'count' => count($incidents),
        'data' => $incidents
    ]);

} catch (Throwable $e) {

    error_log(
        'MDRRMO incident list API error: ' .
        $e->getMessage()
    );

    mdrrmoIncidentListResponse(500, [
        'success' => false,
        'message' => 'Unable to retrieve emergency reports.'
    ]);
}

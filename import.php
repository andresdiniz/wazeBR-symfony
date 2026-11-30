<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

const MAX_IMPORT_ITEMS = 1000;
const MAX_RESPONSE_BYTES = 5242880;

$dbConfig = [
    'host' => getenv('DATABASE_HOST') ?: 'localhost',
    'port' => getenv('DATABASE_PORT') ?: '3306',
    'database' => getenv('DATABASE_NAME') ?: 'wazebr',
    'username' => getenv('DATABASE_USER') ?: 'root',
    'password' => getenv('DATABASE_PASSWORD') ?: '',
    'charset' => 'utf8mb4',
];

$apiConfig = [
    'base_url' => getenv('WAZE_API_URL') ?: 'https://api.waze.com',
    'allowed_hosts' => array_values(array_filter(array_map('trim', explode(',', getenv('WAZE_ALLOWED_HOSTS') ?: 'api.waze.com')))),
    'api_key' => getenv('WAZE_API_KEY') ?: '',
    'timeout' => 30,
];

function assertAllowedApiUrl(string $baseUrl, array $allowedHosts): void
{
    $parts = parse_url($baseUrl);

    if ($parts === false
        || ($parts['scheme'] ?? '') !== 'https'
        || !isset($parts['host'])
        || $allowedHosts === []
        || !in_array(strtolower($parts['host']), $allowedHosts, true)
    ) {
        throw new RuntimeException('WAZE_API_URL is not an allowed HTTPS host.');
    }
}

function fetchJson(string $url, string $apiKey, int $timeout): array
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXFILESIZE => MAX_RESPONSE_BYTES,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Accept: application/json',
        ],
    ]);

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        throw new RuntimeException('HTTP request failed.');
    }

    if ($httpCode !== 200) {
        throw new RuntimeException('Unexpected HTTP status: ' . $httpCode);
    }

    $data = json_decode($response, true);

    if (!is_array($data)) {
        throw new RuntimeException('Invalid JSON response.');
    }

    return $data;
}

function normalizeText(mixed $value, int $maxLength = 255): ?string
{
    if (!is_scalar($value)) {
        return null;
    }

    $value = trim((string) $value);

    return $value === '' ? null : mb_substr($value, 0, $maxLength);
}

function normalizeFloat(mixed $value): ?float
{
    return is_numeric($value) ? (float) $value : null;
}

function normalizeInt(mixed $value, int $default = 0): int
{
    return is_numeric($value) ? (int) $value : $default;
}

function connectDatabase(array $dbConfig): PDO
{
    return new PDO(
        sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $dbConfig['host'],
            $dbConfig['port'],
            $dbConfig['database'],
            $dbConfig['charset']
        ),
        $dbConfig['username'],
        $dbConfig['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

function importTrafficData(array $dbConfig, array $apiConfig): array
{
    $results = ['success' => 0, 'failed' => 0, 'skipped' => 0, 'errors' => [], 'timestamp' => date('c')];

    try {
        assertAllowedApiUrl($apiConfig['base_url'], $apiConfig['allowed_hosts']);
        $pdo = connectDatabase($dbConfig);
        $data = fetchJson(rtrim($apiConfig['base_url'], '/') . '/traffic/live', $apiConfig['api_key'], $apiConfig['timeout']);

        if (!isset($data['alerts']) || !is_array($data['alerts'])) {
            throw new RuntimeException('Invalid traffic API response structure.');
        }

        $alerts = array_slice($data['alerts'], 0, MAX_IMPORT_ITEMS);
        $results['skipped'] = max(0, count($data['alerts']) - count($alerts));

        $stmt = $pdo->prepare("
            INSERT INTO traffic_alerts (
                uuid, type, subtype, location, latitude, longitude,
                reported_by, reliability, confidence, timestamp, created_at
            ) VALUES (
                :uuid, :type, :subtype, :location, :latitude, :longitude,
                :reported_by, :reliability, :confidence, :timestamp, NOW()
            ) ON DUPLICATE KEY UPDATE
                type = VALUES(type),
                subtype = VALUES(subtype),
                location = VALUES(location),
                latitude = VALUES(latitude),
                longitude = VALUES(longitude),
                reported_by = VALUES(reported_by),
                reliability = VALUES(reliability),
                confidence = VALUES(confidence),
                timestamp = VALUES(timestamp),
                updated_at = NOW()
        ");

        foreach ($alerts as $alert) {
            if (!is_array($alert) || !isset($alert['uuid']) || !is_scalar($alert['uuid'])) {
                $results['skipped']++;
                continue;
            }

            try {
                $stmt->execute([
                    ':uuid' => normalizeText($alert['uuid'], 191),
                    ':type' => normalizeText($alert['type'] ?? null, 100),
                    ':subtype' => normalizeText($alert['subtype'] ?? null, 100),
                    ':location' => normalizeText($alert['location'] ?? null, 500),
                    ':latitude' => normalizeFloat($alert['latitude'] ?? null),
                    ':longitude' => normalizeFloat($alert['longitude'] ?? null),
                    ':reported_by' => normalizeText($alert['reported_by'] ?? null, 191),
                    ':reliability' => normalizeInt($alert['reliability'] ?? 0),
                    ':confidence' => normalizeInt($alert['confidence'] ?? 0),
                    ':timestamp' => normalizeText($alert['timestamp'] ?? date('c'), 32),
                ]);
                $results['success']++;
            } catch (Throwable $e) {
                $results['failed']++;
                $results['errors'][] = [
                    'uuid' => normalizeText($alert['uuid'] ?? null, 191) ?? 'unknown',
                    'error' => 'insert_failed',
                ];
            }
        }
    } catch (Throwable $e) {
        $results['errors'][] = ['type' => 'critical', 'error' => 'import_failed'];
    }

    return $results;
}

function importJamData(array $dbConfig, array $apiConfig): array
{
    $results = ['success' => 0, 'failed' => 0, 'skipped' => 0, 'errors' => [], 'timestamp' => date('c')];

    try {
        assertAllowedApiUrl($apiConfig['base_url'], $apiConfig['allowed_hosts']);
        $pdo = connectDatabase($dbConfig);
        $data = fetchJson(rtrim($apiConfig['base_url'], '/') . '/jams/live', $apiConfig['api_key'], $apiConfig['timeout']);

        if (!isset($data['jams']) || !is_array($data['jams'])) {
            throw new RuntimeException('Invalid jams API response structure.');
        }

        $jams = array_slice($data['jams'], 0, MAX_IMPORT_ITEMS);
        $results['skipped'] = max(0, count($data['jams']) - count($jams));

        $stmt = $pdo->prepare("
            INSERT INTO traffic_jams (
                uuid, level, speed, delay, length, line,
                start_latitude, start_longitude, end_latitude, end_longitude,
                timestamp, created_at
            ) VALUES (
                :uuid, :level, :speed, :delay, :length, :line,
                :start_lat, :start_lon, :end_lat, :end_lon,
                :timestamp, NOW()
            ) ON DUPLICATE KEY UPDATE
                level = VALUES(level),
                speed = VALUES(speed),
                delay = VALUES(delay),
                length = VALUES(length),
                line = VALUES(line),
                timestamp = VALUES(timestamp),
                updated_at = NOW()
        ");

        foreach ($jams as $jam) {
            if (!is_array($jam) || !isset($jam['uuid']) || !is_scalar($jam['uuid'])) {
                $results['skipped']++;
                continue;
            }

            try {
                $stmt->execute([
                    ':uuid' => normalizeText($jam['uuid'], 191),
                    ':level' => normalizeInt($jam['level'] ?? 0),
                    ':speed' => normalizeFloat($jam['speed'] ?? 0) ?? 0.0,
                    ':delay' => normalizeInt($jam['delay'] ?? 0),
                    ':length' => normalizeFloat($jam['length'] ?? 0) ?? 0.0,
                    ':line' => json_encode(is_array($jam['line'] ?? null) ? $jam['line'] : [], JSON_THROW_ON_ERROR),
                    ':start_lat' => normalizeFloat($jam['start_latitude'] ?? null),
                    ':start_lon' => normalizeFloat($jam['start_longitude'] ?? null),
                    ':end_lat' => normalizeFloat($jam['end_latitude'] ?? null),
                    ':end_lon' => normalizeFloat($jam['end_longitude'] ?? null),
                    ':timestamp' => normalizeText($jam['timestamp'] ?? date('c'), 32),
                ]);
                $results['success']++;
            } catch (Throwable $e) {
                $results['failed']++;
                $results['errors'][] = [
                    'uuid' => normalizeText($jam['uuid'] ?? null, 191) ?? 'unknown',
                    'error' => 'insert_failed',
                ];
            }
        }
    } catch (Throwable $e) {
        $results['errors'][] = ['type' => 'critical', 'error' => 'import_failed'];
    }

    return $results;
}

function logImportResults(array $results, string $logFile): void
{
    $directory = dirname($logFile);

    if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
        return;
    }

    $logEntry = sprintf(
        "[%s] Import completed - Success: %d, Failed: %d, Skipped: %d, Errors: %d\n",
        $results['timestamp'],
        $results['success'],
        $results['failed'],
        $results['skipped'],
        count($results['errors'])
    );

    file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
}

$logDirectory = __DIR__ . '/var/log';

$trafficResults = importTrafficData($dbConfig, $apiConfig);
logImportResults($trafficResults, $logDirectory . '/traffic_import.log');

$jamResults = importJamData($dbConfig, $apiConfig);
logImportResults($jamResults, $logDirectory . '/jams_import.log');

echo "Traffic import: {$trafficResults['success']} success, {$trafficResults['failed']} failed, {$trafficResults['skipped']} skipped\n";
echo "Jam import: {$jamResults['success']} success, {$jamResults['failed']} failed, {$jamResults['skipped']} skipped\n";

<?php
declare(strict_types=1);

/** Shared helpers for the ResourceHub identity component. */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function respond(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function db(): mysqli
{
    $configPath = getenv('RESOURCEHUB_DB_CONFIG') ?: dirname(__DIR__, 2) . '/db_config.php';
    if (!is_file($configPath)) {
        respond(['error' => 'Database configuration is missing'], 500);
    }

    $config = require $configPath;
    $connection = new mysqli(
        $config['host'] ?? 'localhost',
        $config['username'] ?? 'root',
        $config['password'] ?? '',
        $config['dbname'] ?? 'resources'
    );

    if ($connection->connect_error) {
        respond(['error' => 'Database connection failed'], 500);
    }

    $connection->set_charset('utf8mb4');
    return $connection;
}

function requestBody(): array
{
    $body = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($body)) {
        respond(['error' => 'Request body must be valid JSON'], 400);
    }
    return $body;
}

function bearerToken(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/^Bearer\s+(.+)$/i', trim($header), $matches) !== 1) {
        return null;
    }
    return trim($matches[1]);
}

function authenticatedUser(mysqli $connection): array
{
    $token = bearerToken();
    if ($token === null || strlen($token) < 32) {
        respond(['error' => 'Bearer access token is required'], 401);
    }

    $tokenHash = hash('sha256', $token);
    $query = $connection->prepare(
        'SELECT u.id, u.username, u.email, u.role
         FROM identity_sessions s
         INNER JOIN identity_users u ON u.id = s.user_id
         WHERE s.token_hash = ? AND s.expires_at > UTC_TIMESTAMP()'
    );
    $query->bind_param('s', $tokenHash);
    $query->execute();
    $user = $query->get_result()->fetch_assoc();
    $query->close();

    if (!$user) {
        respond(['error' => 'Access token is invalid or expired'], 401);
    }

    return $user;
}

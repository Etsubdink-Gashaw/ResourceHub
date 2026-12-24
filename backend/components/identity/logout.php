<?php
declare(strict_types=1);
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(['error' => 'Method not allowed'], 405);
}

$token = bearerToken();
if ($token === null) {
    respond(['error' => 'Bearer access token is required'], 401);
}

$connection = db();
$tokenHash = hash('sha256', $token);
$delete = $connection->prepare('DELETE FROM identity_sessions WHERE token_hash = ?');
$delete->bind_param('s', $tokenHash);
$delete->execute();
$delete->close();
$connection->close();

respond(['message' => 'Logged out successfully']);

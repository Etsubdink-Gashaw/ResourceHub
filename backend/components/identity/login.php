<?php
declare(strict_types=1);
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(['error' => 'Method not allowed'], 405);
}

$input = requestBody();
$email = strtolower(trim((string)($input['email'] ?? '')));
$password = (string)($input['password'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    respond(['error' => 'Email and password are required'], 422);
}

$connection = db();
$query = $connection->prepare(
    'SELECT id, username, email, password_hash, role FROM identity_users WHERE email = ? LIMIT 1'
);
$query->bind_param('s', $email);
$query->execute();
$user = $query->get_result()->fetch_assoc();
$query->close();

if (!$user || !password_verify($password, $user['password_hash'])) {
    $connection->close();
    respond(['error' => 'Invalid email or password'], 401);
}

$plainToken = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $plainToken);
$insert = $connection->prepare(
    'INSERT INTO identity_sessions (user_id, token_hash, expires_at)
     VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR))'
);
$insert->bind_param('is', $user['id'], $tokenHash);
if (!$insert->execute()) {
    $insert->close();
    $connection->close();
    respond(['error' => 'Could not create access session'], 500);
}
$insert->close();
$connection->close();

unset($user['password_hash']);
respond(['access_token' => $plainToken, 'token_type' => 'Bearer', 'expires_in' => 86400, 'user' => $user]);

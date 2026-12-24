<?php
declare(strict_types=1);
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(['error' => 'Method not allowed'], 405);
}

$input = requestBody();
$username = trim((string)($input['username'] ?? ''));
$email = strtolower(trim((string)($input['email'] ?? '')));
$password = (string)($input['password'] ?? '');

if (!preg_match('/^[A-Za-z0-9_]{3,40}$/', $username)) {
    respond(['error' => 'Username must be 3-40 letters, numbers, or underscores'], 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(['error' => 'A valid email is required'], 422);
}
if (strlen($password) < 8) {
    respond(['error' => 'Password must be at least 8 characters'], 422);
}

$connection = db();
$check = $connection->prepare('SELECT id FROM identity_users WHERE username = ? OR email = ? LIMIT 1');
$check->bind_param('ss', $username, $email);
$check->execute();
if ($check->get_result()->num_rows > 0) {
    $check->close();
    $connection->close();
    respond(['error' => 'Username or email is already registered'], 409);
}
$check->close();

$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$role = 'student';
$insert = $connection->prepare(
    'INSERT INTO identity_users (username, email, password_hash, role) VALUES (?, ?, ?, ?)'
);
$insert->bind_param('ssss', $username, $email, $passwordHash, $role);
if (!$insert->execute()) {
    $insert->close();
    $connection->close();
    respond(['error' => 'Could not create account'], 500);
}

$userId = $insert->insert_id;
$insert->close();
$connection->close();

respond([
    'message' => 'Account created successfully',
    'user' => ['id' => $userId, 'username' => $username, 'email' => $email, 'role' => $role],
], 201);

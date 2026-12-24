<?php
declare(strict_types=1);
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    respond(['error' => 'Method not allowed'], 405);
}

$connection = db();
$user = authenticatedUser($connection);
$connection->close();
respond(['user' => $user]);

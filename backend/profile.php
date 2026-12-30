<?php
require_once __DIR__ . '/headers.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["error" => "Method not allowed"]);
    exit();
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["error" => "Not authenticated"]);
    exit();
}

$db = require __DIR__ . '/db_config.php';
$conn = new mysqli($db['host'], $db['username'], $db['password'], $db['dbname'], (int)($db['port'] ?? 3306));

if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["error" => "Database connection failed"]);
    exit();
}

$userId = (int) $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT id, username, email, role FROM login WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows !== 1) {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
    }
    session_destroy();
    http_response_code(401);
    echo json_encode(["error" => "Not authenticated"]);
    $stmt->close();
    $conn->close();
    exit();
}

$row = $res->fetch_assoc();

http_response_code(200);
echo json_encode([
    "user" => [
        "id" => (int) $row["id"],
        "username" => $row["username"],
        "email" => $row["email"],
        "role" => $row["role"],
    ],
]);

$stmt->close();
$conn->close();

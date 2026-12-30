<?php
require_once __DIR__ . '/headers.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$db = require __DIR__ . '/db_config.php';
$conn = new mysqli($db['host'], $db['username'], $db['password'], $db['dbname'], (int)($db['port'] ?? 3306));

if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["result" => "Database connection failed"]);
    exit();
}

$eData = file_get_contents("php://input");

$dData = json_decode($eData, true);

if (!is_array($dData) || !isset($dData['user'], $dData['email'], $dData['password'])) {
    echo json_encode([
        "result" => "Invalid JSON or missing keys",
        "raw" => $eData
    ]);
    exit();
}

$user = $dData['user'];
$email = $dData['email'];
$password = $dData['password'];
$result = "";

if ($user !== "" && $email !== "" && $password !== "") {
    $stmt = $conn->prepare("SELECT * FROM login WHERE username = ?");
    $stmt->bind_param("s", $user);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows > 0) {
        $row = $res->fetch_assoc();

        if ($email !== $row['email']) {
            $result = "Invalid email!";
        } else {
            // Use password_verify to check if the plain password matches the hashed password
            if (!password_verify($password, $row['password'])) {
                $result = "Invalid password!";
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $row['id'];
                $_SESSION['role'] = $row['role'] ?? 'student';
                $result = "Logged in successfully! Redirecting...";
            }
        }
    } else {
        $result = "Invalid username!";
    }
} else {
    $result = "All fields are required!";
}

echo json_encode(["result" => $result, "role" => $_SESSION['role'] ?? null]);
$conn->close();
?>

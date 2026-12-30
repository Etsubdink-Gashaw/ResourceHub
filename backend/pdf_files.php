<?php
require_once __DIR__ . '/headers.php';
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/pdf_paths.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if (!isset($_SESSION['user_id'])) {
    rh_json_error(401, 'Not authenticated');
}

$db = require __DIR__ . '/db_config.php';
try {
    $conn = new PDO(
        "mysql:host={$db['host']};dbname={$db['dbname']};charset=utf8mb4",
        $db['username'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    rh_json_error(500, 'Database connection failed');
}

function rh_like_term($text, $spacesAsWildcards = false) {
    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string)$text);
    if ($spacesAsWildcards) {
        $escaped = str_replace(' ', '%', $escaped);
    }
    return '%' . $escaped . '%';
}

function rh_book_download_path(array $row) {
    return 'download.php?file_name=' . rawurlencode($row['file_name'])
        . '&year=' . rawurlencode((string)$row['year']);
}

function rh_book_payload(array $row) {
    return [
        'id' => (int)$row['id'],
        'file_name' => $row['file_name'],
        'year' => $row['year'],
        'course_name' => $row['course_name'],
        'file_size' => (float)$row['file_size'],
        'available' => rh_resolve_pdf_path($row['file_path'], $row['file_name'], 'books') !== false,
        'download_url' => rh_book_download_path($row),
    ];
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $year = isset($_GET['year']) ? trim((string)$_GET['year']) : '';
    $q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';

    if ($year !== '' && !ctype_digit($year)) {
        rh_json_error(400, 'Invalid year');
    }

    $sql = 'SELECT id, file_name, file_path, year, course_name, file_size FROM books_table WHERE status = \'approved\'';
    $params = [];

    if ($year !== '') {
        $sql .= ' AND year = ?';
        $params[] = $year;
    }

    if ($q !== '') {
        $like = rh_like_term($q);
        $sql .= " AND (file_name LIKE ? ESCAPE '\\\\' OR course_name LIKE ? ESCAPE '\\\\')";
        $params[] = $like;
        $params[] = $like;
    }

    $sql .= ' ORDER BY course_name ASC, file_name ASC';

    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $books = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $books[] = rh_book_payload($row);
        }
        echo json_encode(['books' => $books]);
    } catch (PDOException $e) {
        rh_json_error(500, 'Database error');
    }
    exit();
}

if ($method !== 'POST') {
    rh_json_error(405, 'Method not allowed');
}

$input = file_get_contents('php://input');
if (empty($input)) {
    rh_json_error(400, 'Request body cannot be empty');
}

$data = json_decode($input, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    rh_json_error(400, 'Invalid JSON data');
}

if (!isset($data['course_name']) || trim((string)$data['course_name']) === '') {
    rh_json_error(400, 'Course name is required');
}

$courseName = trim((string)$data['course_name']);
$year = isset($data['year']) ? trim((string)$data['year']) : '';

if ($year !== '' && !ctype_digit($year)) {
    rh_json_error(400, 'Invalid year');
}

try {
    $sql = "SELECT id, file_name, file_path, year, course_name, file_size
            FROM books_table
            WHERE course_name LIKE ? ESCAPE '\\\\' AND status = 'approved'";
    $params = [rh_like_term($courseName, true)];

    if ($year !== '') {
        $sql .= ' AND year = ?';
        $params[] = $year;
    }

    $sql .= ' ORDER BY id LIMIT 1';
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        echo json_encode([
            'success' => true,
            'book' => rh_book_payload($row),
            'download_url' => rh_book_download_path($row),
        ]);
    } else {
        $courses = $conn->query('SELECT DISTINCT course_name FROM books_table WHERE status = \'approved\' ORDER BY course_name')->fetchAll(PDO::FETCH_COLUMN);
        http_response_code(404);
        echo json_encode([
            'error' => 'No resources found for: ' . $courseName,
            'available_courses' => $courses,
        ]);
    }
} catch (PDOException $e) {
    rh_json_error(500, 'Database error');
}

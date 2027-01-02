<?php
require_once __DIR__ . '/pdf_paths.php';

function admin_session_headers() {
    require_once __DIR__ . '/headers.php';
}

function admin_json($status, array $payload) {
    http_response_code($status);
    echo json_encode($payload);
    exit();
}

function admin_db() {
    $db = require __DIR__ . '/db_config.php';
    $conn = new mysqli($db['host'], $db['username'], $db['password'], $db['dbname'], (int)($db['port'] ?? 3306));
    if ($conn->connect_error) {
        admin_json(500, ['error' => 'Database connection failed']);
    }
    $conn->set_charset('utf8mb4');
    return $conn;
}

function admin_destroy_session() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function auth_require_user($conn) {
    if (!isset($_SESSION['user_id']) || !ctype_digit((string)$_SESSION['user_id'])) {
        admin_json(401, ['error' => 'Not authenticated']);
    }

    $stmt = $conn->prepare('SELECT id, username, email, role FROM login WHERE id = ? LIMIT 1');
    $userId = (int)$_SESSION['user_id'];
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        admin_destroy_session();
        admin_json(401, ['error' => 'Not authenticated']);
    }

    return $row;
}

function admin_require($conn) {
    $row = auth_require_user($conn);

    if ($row['role'] !== 'admin') {
        admin_json(403, ['error' => 'Administrator access required']);
    }

    return $row;
}

function admin_like_term($text) {
    $text = trim((string)$text);
    $text = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text);
    return '%' . preg_replace('/\s+/', '%', $text) . '%';
}

function admin_read_json() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        admin_json(400, ['error' => 'Invalid JSON body']);
    }
    return $data;
}

function admin_validate_year($value) {
    $value = trim((string)$value);
    if ($value === '') return '';
    if (!preg_match('/^[1-9]$/', $value)) {
        admin_json(400, ['error' => 'Year must be a single digit from 1 to 9']);
    }
    return $value;
}

function admin_validate_course($value) {
    $value = trim((string)$value);
    if ($value === '') return '';
    if (mb_strlen($value) > 255) {
        admin_json(400, ['error' => 'Course name is too long']);
    }
    return preg_replace('/\s+/', ' ', $value);
}

function admin_validate_status($value) {
    $value = trim((string)$value);
    if (!in_array($value, ['approved', 'pending', 'rejected'], true)) {
        admin_json(400, ['error' => 'Status must be approved, pending, or rejected']);
    }
    return $value;
}

function admin_validate_chapter($value) {
    if ($value === null || $value === '') return null;
    if (!ctype_digit((string)$value) || (int)$value < 1 || (int)$value > 999) {
        admin_json(400, ['error' => 'Chapter must be a positive integer']);
    }
    return (int)$value;
}

function admin_safe_file_name($originalName) {
    $base = pathinfo((string)$originalName, PATHINFO_FILENAME);
    $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $base) ?? '');
    $slug = trim($slug, '-');
    if ($slug === '') $slug = 'document';
    if (strlen($slug) > 60) $slug = substr($slug, 0, 60);
    return $slug . '-' . bin2hex(random_bytes(6)) . '.pdf';
}

function admin_upload_pdf($field, $collection) {
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        admin_json(400, ['error' => 'A PDF file is required']);
    }
    $file = $_FILES[$field];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'Uploaded file exceeds server limit',
            UPLOAD_ERR_FORM_SIZE => 'Uploaded file exceeds form limit',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
            UPLOAD_ERR_NO_FILE => 'A PDF file is required',
            UPLOAD_ERR_NO_TMP_DIR => 'Upload temporary directory missing',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write uploaded file',
            UPLOAD_ERR_EXTENSION => 'Upload blocked by extension',
        ];
        admin_json(400, ['error' => $messages[$file['error']] ?? 'File upload failed']);
    }

    $maxBytes = 20 * 1024 * 1024;
    if ((int)$file['size'] <= 0 || (int)$file['size'] > $maxBytes) {
        admin_json(413, ['error' => 'PDF must be between 1 byte and 20 MB']);
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        admin_json(400, ['error' => 'Invalid uploaded file']);
    }

    $handle = fopen($file['tmp_name'], 'rb');
    if (!$handle) {
        admin_json(400, ['error' => 'Could not read uploaded file']);
    }
    $header = fread($handle, 5);
    fclose($handle);
    if ($header !== '%PDF-') {
        admin_json(415, ['error' => 'Only valid PDF files are accepted']);
    }
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        if ($mime !== 'application/pdf') {
            admin_json(415, ['error' => 'Only valid PDF files are accepted']);
        }
    }

    $root = rh_collection_root($collection);
    if (!$root || !is_writable($root)) {
        admin_json(500, ['error' => 'Storage directory is unavailable']);
    }

    $safeName = admin_safe_file_name($file['name'] ?? 'document.pdf');
    $target = $root . DIRECTORY_SEPARATOR . $safeName;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        admin_json(500, ['error' => 'Failed to store uploaded PDF']);
    }
    @chmod($target, 0644);

    $segment = $collection === 'books' ? 'bigBooks' : 'handouts';
    return [
        'file_name' => $safeName,
        'file_path' => 'Bookscollection/' . $segment . '/' . $safeName,
        'absolute_path' => $target,
        'file_size' => round((int)$file['size'] / (1024 * 1024), 2),
    ];
}

function admin_delete_stored_file($storedPath, $fileName, $collection) {
    $resolved = rh_resolve_pdf_path($storedPath, $fileName, $collection);
    $root = rh_collection_root($collection);
    if ($resolved && $root && rh_path_is_inside($resolved, $root) && is_file($resolved)) {
        @unlink($resolved);
    }
}

function admin_resource_payload(array $row, $collection) {
    $available = (bool)rh_resolve_pdf_path($row['file_path'], $row['file_name'], $collection);
    $payload = [
        'id' => (int)$row['id'],
        'file_name' => $row['file_name'],
        'year' => $row['year'] !== null ? (string)$row['year'] : '',
        'course_name' => $row['course_name'] !== null ? (string)$row['course_name'] : '',
        'file_size' => (float)$row['file_size'],
        'status' => (string)($row['status'] ?? 'approved'),
        'downloads' => (int)($row['download_count'] ?? 0),
        'available' => $available,
    ];
    if ($collection === 'handouts') {
        $payload['chapter'] = $row['chapter'] !== null ? (int)$row['chapter'] : null;
    }
    return $payload;
}

function admin_get_resource($conn, $table, $id) {
    $stmt = $conn->prepare("SELECT id, file_name, file_path, year, course_name, file_size, status, download_count, created_at" . ($table === 'handouts_table' ? ', chapter' : '') . " FROM `$table` WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

function admin_list_resources($conn, $table, $collection) {
    $q = trim((string)($_GET['q'] ?? ''));
    $year = trim((string)($_GET['year'] ?? ''));
    $where = [];
    $params = [];
    $types = '';
    if ($q !== '') {
        $term = admin_like_term($q);
        $where[] = "(file_name LIKE ? ESCAPE '\\\\' OR course_name LIKE ? ESCAPE '\\\\')";
        $params[] = $term;
        $params[] = $term;
        $types .= 'ss';
    }
    if ($year !== '') {
        $where[] = 'year = ?';
        $params[] = admin_validate_year($year);
        $types .= 's';
    }
    $sql = "SELECT id, file_name, file_path, year, course_name, file_size, status, download_count, created_at" . ($table === 'handouts_table' ? ', chapter' : '') . " FROM `$table`";
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY year ASC, course_name ASC, file_name ASC';
    $stmt = $conn->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $items = [];
    while ($row = $res->fetch_assoc()) {
        $items[] = admin_resource_payload($row, $collection);
    }
    $stmt->close();
    admin_json(200, [$collection === 'books' ? 'books' : 'handouts' => $items]);
}

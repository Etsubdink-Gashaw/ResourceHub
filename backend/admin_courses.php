<?php
require_once __DIR__ . '/admin_auth.php';
admin_session_headers();
$conn = admin_db();
$admin = admin_require($conn);
$method = $_SERVER['REQUEST_METHOD'];

function admin_course_payload(array $row) {
    return [
        'id' => (int)$row['id'],
        'course_name' => $row['name'],
        'year' => (string)$row['year'],
        'semester' => (int)$row['semester'],
        'department' => isset($row['department']) ? $row['department'] : null,
    ];
}

function admin_validate_semester($value) {
    $value = trim((string)$value);
    if ($value === '') $value = '1';
    if (!ctype_digit($value) || (int)$value < 1 || (int)$value > 2) {
        admin_json(400, ['error' => 'Semester must be 1 or 2']);
    }
    return (int)$value;
}

function admin_default_department($conn) {
    $row = $conn->query('SELECT id, name FROM departments ORDER BY id ASC LIMIT 1')->fetch_assoc();
    if (!$row) {
        admin_json(409, ['error' => 'No departments configured; seed the departments table first']);
    }
    return $row;
}

function admin_department_for($conn, $departmentId) {
    if ($departmentId === null || $departmentId === '') {
        return admin_default_department($conn);
    }
    $stmt = $conn->prepare('SELECT id, name FROM departments WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $departmentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        admin_json(400, ['error' => 'Unknown department id']);
    }
    return $row;
}

function admin_course_exists($conn, $departmentId, $name, $year, $semester) {
    $stmt = $conn->prepare('SELECT id FROM courses WHERE department_id = ? AND name = ? AND year = ? AND semester = ? LIMIT 1');
    $stmt->bind_param('isii', $departmentId, $name, $year, $semester);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int)$row['id'] : null;
}

function admin_fetch_course($conn, $id) {
    $stmt = $conn->prepare('SELECT c.id, c.name, c.year, c.semester, c.department_id, d.name AS department
                            FROM courses c JOIN departments d ON d.id = c.department_id
                            WHERE c.id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

if ($method === 'GET') {
    $q = trim((string)($_GET['q'] ?? ''));
    $sql = 'SELECT c.id, c.name, c.year, c.semester, d.name AS department
            FROM courses c JOIN departments d ON d.id = c.department_id';
    $params = [];
    $types = '';
    if ($q !== '') {
        $term = admin_like_term($q);
        $sql .= " WHERE c.name LIKE ? ESCAPE '\\\\'";
        $params = [$term];
        $types = 's';
    }
    $sql .= ' ORDER BY c.year ASC, c.semester ASC, c.name ASC';
    $stmt = $conn->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $courses = [];
    while ($row = $res->fetch_assoc()) {
        $courses[] = admin_course_payload($row);
    }
    $stmt->close();
    admin_json(200, ['courses' => $courses]);
}

if ($method === 'POST') {
    $data = admin_read_json();
    $name = trim((string)($data['course_name'] ?? ($data['name'] ?? '')));
    if ($name === '' || mb_strlen($name) > 150) {
        admin_json(400, ['error' => 'Course name is required (150 characters max)']);
    }
    $name = preg_replace('/\s+/', ' ', $name);
    $year = admin_validate_year($data['year'] ?? '');
    if ($year === '') admin_json(400, ['error' => 'Year must be a single digit from 1 to 9']);
    $semester = admin_validate_semester($data['semester'] ?? '1');
    $department = admin_department_for($conn, $data['department_id'] ?? null);

    if (admin_course_exists($conn, (int)$department['id'], $name, $year, $semester)) {
        admin_json(409, ['error' => 'This course already exists for that year and semester']);
    }

    $stmt = $conn->prepare('INSERT INTO courses (department_id, name, year, semester) VALUES (?, ?, ?, ?)');
    $departmentId = (int)$department['id'];
    $stmt->bind_param('isii', $departmentId, $name, $year, $semester);
    if (!$stmt->execute()) admin_json(500, ['error' => 'Failed to create course']);
    $id = (int)$conn->insert_id;
    $stmt->close();
    admin_json(201, ['success' => true, 'course' => admin_course_payload(admin_fetch_course($conn, $id))]);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $data = admin_read_json();
    $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) admin_json(400, ['error' => 'Valid course id is required']);
    $existing = admin_fetch_course($conn, $id);
    if (!$existing) admin_json(404, ['error' => 'Course not found']);

    $name = array_key_exists('course_name', $data) || array_key_exists('name', $data)
        ? preg_replace('/\s+/', ' ', trim((string)($data['course_name'] ?? $data['name'])))
        : $existing['name'];
    if ($name === '' || mb_strlen($name) > 150) {
        admin_json(400, ['error' => 'Course name is required (150 characters max)']);
    }
    $year = array_key_exists('year', $data) ? admin_validate_year($data['year']) : (string)$existing['year'];
    $semester = array_key_exists('semester', $data) ? admin_validate_semester($data['semester']) : (int)$existing['semester'];

    $conflict = admin_course_exists($conn, (int)$existing['department_id'], $name, $year, $semester);
    if ($conflict && $conflict !== $id) {
        admin_json(409, ['error' => 'Another course already uses that name, year, and semester']);
    }

    $stmt = $conn->prepare('UPDATE courses SET name = ?, year = ?, semester = ? WHERE id = ?');
    $stmt->bind_param('siii', $name, $year, $semester, $id);
    if (!$stmt->execute()) admin_json(500, ['error' => 'Failed to update course']);
    $stmt->close();

    // Keep linked resource rows discoverable under the course's new label/year.
    $updatedResources = 0;
    if ($name !== $existing['name'] || $year !== (string)$existing['year']) {
        foreach (['books_table', 'handouts_table'] as $table) {
            $stmt = $conn->prepare("UPDATE `$table` SET course_name = ?, year = ? WHERE course_name = ? AND year = ?");
            $stmt->bind_param('ssss', $name, $year, $existing['name'], (string)$existing['year']);
            $stmt->execute();
            $updatedResources += (int)$stmt->affected_rows;
            $stmt->close();
        }
    }

    admin_json(200, ['success' => true, 'course' => admin_course_payload(admin_fetch_course($conn, $id)), 'resources_relinked' => $updatedResources]);
}

if ($method === 'DELETE') {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) admin_json(400, ['error' => 'Valid course id is required']);
    $existing = admin_fetch_course($conn, $id);
    if (!$existing) admin_json(404, ['error' => 'Course not found']);

    $stmt = $conn->prepare('DELETE FROM courses WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    $linked = ['books' => 0, 'handouts' => 0];
    foreach (['books_table' => 'books', 'handouts_table' => 'handouts'] as $table => $key) {
        $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM `$table` WHERE course_name = ? AND year = ?");
        $oldName = $existing['name'];
        $oldYear = (string)$existing['year'];
        $stmt->bind_param('ss', $oldName, $oldYear);
        $stmt->execute();
        $linked[$key] = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
        $stmt->close();
    }

    admin_json(200, ['success' => true, 'deleted' => 1, 'linked_resources' => $linked]);
}

admin_json(405, ['error' => 'Method not allowed']);

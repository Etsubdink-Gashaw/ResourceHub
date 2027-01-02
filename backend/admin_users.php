<?php
require_once __DIR__ . '/admin_auth.php';
admin_session_headers();
$conn = admin_db();
$admin = admin_require($conn);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $q = trim((string)($_GET['q'] ?? ''));
    $sql = 'SELECT id, username, email, role, status, created_at FROM login';
    $params = [];
    $types = '';
    if ($q !== '') {
        $term = admin_like_term($q);
        $sql .= " WHERE username LIKE ? ESCAPE '\\\\' OR email LIKE ? ESCAPE '\\\\'";
        $params = [$term, $term];
        $types = 'ss';
    }
    $sql .= ' ORDER BY id ASC';
    $stmt = $conn->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $users = [];
    while ($row = $res->fetch_assoc()) {
        $users[] = [
            'id' => (int)$row['id'],
            'username' => $row['username'],
            'email' => $row['email'],
            'role' => $row['role'],
            'status' => $row['status'],
            'created_at' => $row['created_at'],
        ];
    }
    $stmt->close();
    admin_json(200, ['users' => $users]);
}

if ($method === 'PATCH' || $method === 'PUT') {
    $data = admin_read_json();
    $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
    $role = trim((string)($data['role'] ?? ''));
    if (!$id || $id < 1) admin_json(400, ['error' => 'Valid user id is required']);
    if (!in_array($role, ['student', 'admin'], true)) admin_json(400, ['error' => 'Role must be student or admin']);

    $stmt = $conn->prepare('SELECT id, role FROM login WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$existing) admin_json(404, ['error' => 'User not found']);

    if ($id === (int)$admin['id'] && $role !== 'admin') {
        admin_json(400, ['error' => 'You cannot remove your own administrator access']);
    }
    if ($existing['role'] === 'admin' && $role === 'student') {
        $admins = (int)$conn->query("SELECT COUNT(*) FROM login WHERE role = 'admin'")->fetch_row()[0];
        if ($admins <= 1) admin_json(400, ['error' => 'At least one administrator must remain']);
    }

    $stmt = $conn->prepare('UPDATE login SET role = ? WHERE id = ?');
    $stmt->bind_param('si', $role, $id);
    $stmt->execute();
    $stmt->close();
    admin_json(200, ['success' => true, 'id' => $id, 'role' => $role]);
}

if ($method === 'DELETE') {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) admin_json(400, ['error' => 'Valid user id is required']);
    if ($id === (int)$admin['id']) admin_json(400, ['error' => 'You cannot delete your own account']);

    $stmt = $conn->prepare('SELECT id, role FROM login WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$existing) admin_json(404, ['error' => 'User not found']);

    if ($existing['role'] === 'admin') {
        $admins = (int)$conn->query("SELECT COUNT(*) FROM login WHERE role = 'admin'")->fetch_row()[0];
        if ($admins <= 1) admin_json(400, ['error' => 'At least one administrator must remain']);
    }

    $stmt = $conn->prepare('DELETE FROM login WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();
    admin_json(200, ['success' => true, 'deleted' => $affected]);
}

admin_json(405, ['error' => 'Method not allowed']);

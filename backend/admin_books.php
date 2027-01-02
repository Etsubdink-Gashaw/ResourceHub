<?php
require_once __DIR__ . '/admin_auth.php';
require_once __DIR__ . '/notification_lib.php';
admin_session_headers();
$conn = admin_db();
$admin = admin_require($conn);
$method = $_SERVER['REQUEST_METHOD'];
$table = 'books_table';
$collection = 'books';

function admin_handle_update($conn, $data, $table, $collection) {
    $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) admin_json(400, ['error' => 'Valid book id is required']);
    $existing = admin_get_resource($conn, $table, $id);
    if (!$existing) admin_json(404, ['error' => 'Book not found']);

    $year = array_key_exists('year', $data) ? admin_validate_year($data['year']) : (string)$existing['year'];
    $course = array_key_exists('course_name', $data) ? admin_validate_course($data['course_name']) : (string)$existing['course_name'];
    $fileName = $existing['file_name'];
    $filePath = $existing['file_path'];
    $fileSize = (float)$existing['file_size'];
    $status = array_key_exists('status', $data) ? admin_validate_status($data['status']) : (string)($existing['status'] ?? 'approved');

    if (!empty($_FILES['pdf'])) {
        $upload = admin_upload_pdf('pdf', $collection);
        $fileName = $upload['file_name'];
        $filePath = $upload['file_path'];
        $fileSize = $upload['file_size'];
        admin_delete_stored_file($existing['file_path'], $existing['file_name'], $collection);
    }

    $stmt = $conn->prepare('UPDATE books_table SET year = ?, course_name = ?, file_name = ?, file_path = ?, file_size = ?, status = ? WHERE id = ?');
    $stmt->bind_param('ssssdsi', $year, $course, $fileName, $filePath, $fileSize, $status, $id);
    if (!$stmt->execute()) admin_json(500, ['error' => 'Failed to update book record']);
    $stmt->close();
    admin_json(200, ['success' => true, 'book' => admin_resource_payload(admin_get_resource($conn, $table, $id), $collection)]);
}

if ($method === 'GET') {
    admin_list_resources($conn, $table, $collection);
}

if ($method === 'POST' && isset($_POST['id'])) {
    admin_handle_update($conn, $_POST, $table, $collection);
}

if ($method === 'POST') {
    $upload = admin_upload_pdf('pdf', $collection);
    $year = admin_validate_year($_POST['year'] ?? '');
    $course = admin_validate_course($_POST['course_name'] ?? '');

    $stmt = $conn->prepare("INSERT INTO books_table (file_name, file_path, year, course_name, file_size, status) VALUES (?, ?, ?, ?, ?, 'approved')");
    $stmt->bind_param('ssssd', $upload['file_name'], $upload['file_path'], $year, $course, $upload['file_size']);
    if (!$stmt->execute()) {
        @unlink($upload['absolute_path']);
        admin_json(500, ['error' => 'Failed to save book record']);
    }
    $id = (int)$conn->insert_id;
    $stmt->close();

    $notification = null;
    try {
        $notification = notify_emit_resource($conn, 'book', $id, $upload['file_name'], $year, (int)$admin['id']);
    } catch (Throwable $e) {
        error_log('Notification emit failed (book #' . $id . '): ' . $e->getMessage());
        $notification = ['skipped' => 'error'];
    }

    admin_json(201, ['success' => true, 'book' => admin_resource_payload(admin_get_resource($conn, $table, $id), $collection), 'notification' => $notification]);
}

if ($method === 'PUT' || $method === 'PATCH') {
    admin_handle_update($conn, admin_read_json(), $table, $collection);
}

if ($method === 'DELETE') {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) admin_json(400, ['error' => 'Valid book id is required']);
    $existing = admin_get_resource($conn, $table, $id);
    if (!$existing) admin_json(404, ['error' => 'Book not found']);

    $stmt = $conn->prepare('DELETE FROM books_table WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    admin_delete_stored_file($existing['file_path'], $existing['file_name'], $collection);
    admin_json(200, ['success' => true, 'deleted' => 1]);
}

admin_json(405, ['error' => 'Method not allowed']);

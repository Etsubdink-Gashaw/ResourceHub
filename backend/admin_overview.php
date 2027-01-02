<?php
require_once __DIR__ . '/admin_auth.php';
admin_session_headers();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') admin_json(405, ['error' => 'Method not allowed']);
$conn = admin_db();
$admin = admin_require($conn);

function rh_scalar_count($conn, $sql) {
    $row = $conn->query($sql)->fetch_row();
    return (int)($row[0] ?? 0);
}

function rh_resource_report($conn, $table) {
    return [
        'total'     => rh_scalar_count($conn, "SELECT COUNT(*) FROM `$table`"),
        'approved'  => rh_scalar_count($conn, "SELECT COUNT(*) FROM `$table` WHERE status = 'approved'"),
        'pending'   => rh_scalar_count($conn, "SELECT COUNT(*) FROM `$table` WHERE status = 'pending'"),
        'rejected'  => rh_scalar_count($conn, "SELECT COUNT(*) FROM `$table` WHERE status = 'rejected'"),
        'downloads' => rh_scalar_count($conn, "SELECT COALESCE(SUM(download_count), 0) FROM `$table`"),
    ];
}

$booksReport = rh_resource_report($conn, 'books_table');
$handoutsReport = rh_resource_report($conn, 'handouts_table');

$counts = [
    // Dashboard headline numbers mirror the reporting component's
    // published-resource metrics, so they match api/reports.php exports.
    'users'     => rh_scalar_count($conn, 'SELECT COUNT(*) FROM login'),
    'active_users' => rh_scalar_count($conn, "SELECT COUNT(*) FROM login WHERE status = 'active'"),
    'students'  => rh_scalar_count($conn, "SELECT COUNT(*) FROM login WHERE role = 'student'"),
    'contributors' => rh_scalar_count($conn, "SELECT COUNT(*) FROM login WHERE role = 'contributor'"),
    'admins'    => rh_scalar_count($conn, "SELECT COUNT(*) FROM login WHERE role = 'admin'"),
    'books'     => $booksReport['approved'],
    'handouts'  => $handoutsReport['approved'],
    'pending'   => $booksReport['pending'] + $handoutsReport['pending'],
    'rejected'  => $booksReport['rejected'] + $handoutsReport['rejected'],
    'downloads' => $booksReport['downloads'] + $handoutsReport['downloads'],
];

$courses = [];
$seen = [];
// Real catalog first: the courses table is the source of truth for the curriculum.
$catalog = $conn->query('SELECT c.id, c.name, c.year, c.semester FROM courses c JOIN departments d ON d.id = c.department_id');
while ($row = $catalog->fetch_assoc()) {
    $norm = strtolower(preg_replace('/[^a-z0-9]/', '', $row['name']));
    $seen[$row['year'] . '|' . $norm] = true;
    $courses[] = [
        'id' => (int)$row['id'],
        'course_name' => $row['name'],
        'year' => (string)$row['year'],
        'semester' => (int)$row['semester'],
        'source' => 'catalog',
    ];
}
// Keep resource-only course labels visible until they are mapped to catalog rows.
$sql = "SELECT year, course_name FROM books_table WHERE status = 'approved' AND course_name IS NOT NULL AND TRIM(course_name) <> ''
        UNION
        SELECT year, course_name FROM handouts_table WHERE status = 'approved' AND course_name IS NOT NULL AND TRIM(course_name) <> ''";
$res = $conn->query($sql);
while ($row = $res->fetch_assoc()) {
    $norm = strtolower(preg_replace('/[^a-z0-9]/', '', $row['course_name']));
    $key = ($row['year'] ?? '') . '|' . $norm;
    if (isset($seen[$key])) continue;
    $seen[$key] = true;
    $courses[] = [
        'course_name' => trim($row['course_name']),
        'year' => $row['year'] ? (string)$row['year'] : '',
        'semester' => null,
        'source' => 'resources',
    ];
}
usort($courses, fn($a, $b) => [$a['year'], $a['semester'] ?? 0, strtolower($a['course_name'])] <=> [$b['year'], $b['semester'] ?? 0, strtolower($b['course_name'])]);
$counts['courses'] = count($courses);

$roleRows = $conn->query('SELECT role, COUNT(*) AS count FROM login GROUP BY role ORDER BY role');
$byRole = [];
while ($row = $roleRows->fetch_assoc()) {
    $byRole[$row['role']] = (int)$row['count'];
}

$recentUsers = [];
        $stmt = $conn->prepare('SELECT id, username, email, role, status, created_at FROM login ORDER BY id DESC LIMIT 5');
$stmt->execute();
$r = $stmt->get_result();
while ($row = $r->fetch_assoc()) {
    $recentUsers[] = [
        'id' => (int)$row['id'],
        'username' => $row['username'],
        'email' => $row['email'],
        'role' => $row['role'],
        'status' => $row['status'],
        'created_at' => $row['created_at'],
    ];
}
$stmt->close();

$recentUploads = [];
$uploads = $conn->query(
    "SELECT 'book' AS resource_type, file_name, course_name, year, status, created_at FROM books_table
     UNION ALL
     SELECT 'handout' AS resource_type, file_name, course_name, year, status, created_at FROM handouts_table
     ORDER BY created_at DESC, file_name ASC LIMIT 6"
);
while ($row = $uploads->fetch_assoc()) {
    $recentUploads[] = [
        'file_name' => $row['file_name'],
        'course_name' => $row['course_name'],
        'year' => $row['year'] ? (string)$row['year'] : '',
        'status' => $row['status'],
        'type' => $row['resource_type'] === 'handout' ? 'Handout' : 'Book',
        'created_at' => $row['created_at'],
    ];
}

$approvals = ['total_submissions' => 0, 'by_status' => ['pending' => 0, 'approved' => 0, 'rejected' => 0]];
try {
    $approvals['total_submissions'] = rh_scalar_count($conn, 'SELECT COUNT(*) FROM submissions');
    $statusRows = $conn->query('SELECT status, COUNT(*) AS count FROM submissions GROUP BY status');
    while ($row = $statusRows->fetch_assoc()) {
        $approvals['by_status'][$row['status']] = (int)$row['count'];
    }
} catch (Throwable $e) {
    // Reporting stays available even when the approvals tables are absent.
}

admin_json(200, [
    'admin' => ['id' => (int)$admin['id'], 'username' => $admin['username'], 'email' => $admin['email']],
    'counts' => $counts,
    'courses' => $courses,
    'recent_users' => $recentUsers,
    'recent_uploads' => $recentUploads,
    'report' => [
        'users' => ['total' => $counts['users'], 'by_role' => $byRole],
        'resources' => ['books' => $booksReport, 'handouts' => $handoutsReport],
        'approvals' => $approvals,
    ],
]);

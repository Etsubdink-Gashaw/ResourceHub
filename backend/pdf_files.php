<?php
/**
 * Endpoint adapter — POST /backend/pdf_files.php {course_name}
 *
 * Legacy book-search endpoint kept for frontend compatibility; now a
 * thin controller over ResourceService::findByCourse (approved books
 * only). Response shape unchanged.
 */
require_once __DIR__ . '/components/common/autoload.php';
require_once __DIR__ . '/pdf_paths.php';

RH_Http::cors();
RH_Http::preflight();
RH_Http::requireMethod('POST');

$data = RH_Http::jsonBody();

if (!isset($data['course_name']) || trim((string) $data['course_name']) === '') {
    RH_Http::error(400, 'Course name is required');
}

$courseName = trim((string) $data['course_name']);

$rows = ResourceService::findByCourse('book', $courseName);

if (!empty($rows)) {
    $file = $rows[0];
    RH_Http::json([
        'success'      => true,
        'file_info'    => [
            'file_name' => $file['file_name'],
            'file_path' => $file['file_path'],
        ],
        'download_url' => rh_endpoint_url('download.php', ['file_name' => $file['file_name']]),
        'match_count'  => count($rows),
    ], 200);
}

http_response_code(404);
header('Content-Type: application/json; charset=UTF-8');
echo json_encode([
    'error' => 'No resources found for: ' . $courseName,
    'available_courses' => ResourceService::availableCourseNames('book'),
]);
exit;

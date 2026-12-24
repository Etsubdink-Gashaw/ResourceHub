<?php
/**
 * Endpoint adapter — POST /backend/download_handouts.php
 *                    {course_name, chapter?}
 *
 * Legacy handout lookup endpoint kept for frontend compatibility; now a
 * thin controller over ResourceService::findByCourse (approved handouts
 * only). Response shape unchanged.
 */
require_once __DIR__ . '/components/common/autoload.php';
require_once __DIR__ . '/pdf_paths.php';

RH_Http::cors();
RH_Http::preflight();
RH_Http::requireMethod('POST');

$data = RH_Http::jsonBody();

if (!isset($data['course_name']) || trim((string) $data['course_name']) === '') {
    rh_json_error(400, 'Invalid request data or missing course name');
}

$courseName     = trim((string) $data['course_name']);
$chapterNumber  = isset($data['chapter']) && $data['chapter'] !== '' ? (int) $data['chapter'] : null;

$rows = ResourceService::findByCourse('handout', $courseName, $chapterNumber);

if (empty($rows)) {
    rh_json_error(404, 'No matching handout found');
}

$row          = $rows[0];
$resolvedPath = rh_resolve_pdf_path($row['file_path'], $row['file_name'], 'handouts');

if ($resolvedPath === false) {
    rh_json_error(404, 'File not found');
}

RH_Http::json([
    'download_url' => rh_endpoint_url('download_handout.php', [
        'id'        => (int) $row['id'],
        'file_name' => $row['file_name'],
    ]),
    'file_name'    => $row['file_name'],
    'match_count'  => count($rows),
], 200);

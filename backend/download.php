<?php
/**
 * Endpoint adapter — GET /backend/download.php?file_name=...
 *
 * Streams an approved book PDF. Path safety and delivery internals stay
 * in pdf_paths.php; the approval-status gate and download counting are
 * owned by the Resource Management component.
 */
require_once __DIR__ . '/components/common/autoload.php';
require_once __DIR__ . '/pdf_paths.php';

RH_Http::cors();
RH_Http::preflight();
RH_Http::requireMethod('GET');

$file_name = rh_validate_pdf_name($_GET['file_name'] ?? '');

if ($file_name === false) {
    rh_json_error(400, 'Valid file name is required');
}

// Only approved resources are publicly downloadable.
$resource = ResourceService::findApprovedByName('book', $file_name);

if ($resource === null) {
    rh_json_error(404, 'File not found');
}

$resolvedPath = rh_resolve_pdf_path($resource['file_path'], $resource['file_name'], 'books');

if ($resolvedPath === false) {
    rh_json_error(404, 'File not found');
}

ResourceService::incrementDownload('book', (int) $resource['id']);

rh_send_pdf($resolvedPath, $resource['file_name']);

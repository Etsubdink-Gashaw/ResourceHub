<?php
/**
 * Endpoint adapter — GET /backend/download_handout.php?id=...
 *
 * Streams an approved handout PDF. Same gating/counting rules as the
 * books download endpoint; both types live in Resource Management.
 */
require_once __DIR__ . '/components/common/autoload.php';
require_once __DIR__ . '/pdf_paths.php';

RH_Http::cors();
RH_Http::preflight();
RH_Http::requireMethod('GET');

$id = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : false;

if ($id === false || $id <= 0) {
    rh_json_error(400, 'Valid handout id is required');
}

// Only approved resources are publicly downloadable.
$resource = ResourceService::findApprovedById('handout', $id);

if ($resource === null) {
    rh_json_error(404, 'Handout not found');
}

$resolvedPath = rh_resolve_pdf_path($resource['file_path'], $resource['file_name'], 'handouts');

if ($resolvedPath === false) {
    rh_json_error(404, 'PDF file not found');
}

ResourceService::incrementDownload('handout', (int) $resource['id']);

rh_send_pdf($resolvedPath, $resource['file_name']);

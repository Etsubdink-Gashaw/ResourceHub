<?php
/**
 * Endpoint adapter — GET /backend/api/reports.php
 *
 *   ?dataset=users|resources|approvals|academic   (required)
 *   &export=xlsx|csv                              (optional download)
 *
 * Admin-only (IAuthorization permission 'view_reports'). All numbers are
 * obtained from the responsible components through their statistics
 * interfaces; Reporting owns no business tables.
 */
require_once dirname(__DIR__) . '/components/common/autoload.php';

RH_Http::cors();
RH_Http::preflight();
RH_Http::requireMethod('GET');

PermissionService::requirePermission('view_reports');

$dataset = isset($_GET['dataset']) ? (string) $_GET['dataset'] : '';

if (!ReportService::validDataset($dataset)) {
    RH_Http::error(400, "dataset must be one of users, resources, approvals, academic");
}

if (!isset($_GET['export']) || $_GET['export'] === '') {
    RH_Http::json(['dataset' => $dataset, 'data' => ReportService::dataset($dataset)], 200);
}

$format = (string) $_GET['export'];
if ($format !== 'xlsx' && $format !== 'csv') {
    RH_Http::error(400, "export must be xlsx or csv");
}

$sheets = ReportService::sheets($dataset);

if ($format === 'csv') {
    $content = CsvWriter::produce($sheets);
    $mime    = 'text/csv';
    $ext     = 'csv';
} else {
    $result  = ExcelWriter::produce($sheets);
    $content = $result['content'];
    $mime    = $result['mime'];
    $ext     = $result['extension'];
}

http_response_code(200);
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="resourcehub-' . $dataset . '.' . $ext . '"');
header('Content-Length: ' . strlen($content));
header('Cache-Control: no-store');

echo $content;
exit;

<?php
/**
 * Unit tests — Reporting component (aggregation via interfaces, exports).
 * Runs inside the disposable resourcehub_test database.
 */

describe('Reporting: interface-backed datasets');

it('returns all four report payloads');
foreach (['users', 'resources', 'approvals', 'academic'] as $dataset) {
    assert_not_null(ReportService::dataset($dataset), "dataset $dataset");
}
assert_false(ReportService::validDataset('bogus'));

it('reflects approval statistics from the Approval Workflow interface');
$approval = ReportService::approvalReport();
assert_equals(0, $approval['total_submissions']);
assert_equals(0, $approval['by_status']['pending']);

it('merges approved resource counts into the academic structure');
$bookId = PublishingService::createPendingResource('book', 2, 'Discrete Mathematics', 'unit_report.pdf', null, 4);
assert_true(PublishingService::publishApprovedResource($bookId, 'book'));

$academic = ReportService::academicReport();
$found = null;
foreach ($academic as $department) {
    foreach ($department['years'] as $yearBlock) {
        if ($yearBlock['year'] !== 2) continue;
        foreach ($yearBlock['semesters'] as $semesterBlock) {
            foreach ($semesterBlock['courses'] as $course) {
                if ($course['name'] === 'Discrete Mathematics') {
                    $found = $course['approved_resources'];
                }
            }
        }
    }
}
assert_equals(1, $found, 'Discrete Mathematics should carry one approved resource');

describe('Reporting: export writers');

$sheets = ReportService::sheets('academic');
it('builds one row per seeded catalog course');
assert_equals(1, count($sheets));
assert_equals(53, count($sheets[0]['rows']));
assert_equals('Department', $sheets[0]['headers'][0]);

it('produces a zip-based xlsx workbook');
$excel = ExcelWriter::produce($sheets);
assert_equals('xlsx', $excel['extension']);
assert_contains($excel['mime'], 'spreadsheetml');
assert_equals('PK', substr($excel['content'], 0, 2));
assert_true(strlen($excel['content']) > 1000);

it('produces CSV bytes with header and escaped values');
$csv = CsvWriter::produce($sheets);
assert_contains($csv, 'Department,Year,Semester,Course,Approved Resources');
assert_contains($csv, 'Software Engineering,2,1,Discrete Mathematics,1');

$quoteSheets = [[
    'sheet_name' => 'Quotes',
    'headers'    => ['Label'],
    'rows'       => [['has, comma and "quote"']],
]];
$quoted = CsvWriter::produce($quoteSheets);
assert_contains($quoted, '"has, comma and ""quote"""');

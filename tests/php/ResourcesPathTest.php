<?php
/**
 * Unit tests — Resource Management component (paths, dedupe, gating).
 * Runs inside the disposable resourcehub_test database.
 */

require_once dirname(dirname(__DIR__)) . '/backend/pdf_paths.php';

describe('Resource Management: PDF path validation');

it('accepts plain file names');
assert_equals('course.pdf', rh_validate_pdf_name('course.pdf'));
assert_equals('course.pdf', rh_validate_pdf_name('  course.pdf  '));

it('rejects traversal, separators, null bytes, and overlong names');
assert_false(rh_validate_pdf_name('../secrets.txt'));
assert_false(rh_validate_pdf_name('folder/file.pdf'));
assert_false(rh_validate_pdf_name("bad\0name.pdf"));
assert_false(rh_validate_pdf_name(str_repeat('a', 300) . '.pdf'));
assert_false(rh_validate_pdf_name(''));

describe('Resource Management: pending publication flow');

it('stages a pending resource that is excluded from public listing');
$pdo = RH_DB::get();
$pendingId = PublishingService::createPendingResource('handout', 2, 'Database Systems', 'unit_pending.pdf', 3, 4);
assert_true($pendingId > 0);

$listedPending = ResourceService::listResources('handout', 2, 'Database Systems');
assert_equals(0, count($listedPending), 'pending handout must not be publicly listed');

it('publishes through IResourcePublishing and makes it listable');
assert_true(PublishingService::publishApprovedResource($pendingId, 'handout'));
$approved = ResourceService::listResources('handout', 2, 'Database Systems');
assert_equals(1, count($approved));
assert_equals('unit_pending.pdf', $approved[0]['file_name']);
assert_equals(3, $approved[0]['chapter']);

it('refuses publication of unknown resources');
assert_false(PublishingService::publishApprovedResource(999999, 'handout'));

it('gates downloads on approved status');
assert_not_null(ResourceService::findApprovedById('handout', $pendingId));
assert_null(ResourceService::findApprovedById('handout', 999999));
assert_null(ResourceService::findApprovedByName('book', 'unit_missing.pdf'));

it('counts downloads through the service');
ResourceService::incrementDownload('handout', $pendingId);
ResourceService::incrementDownload('handout', $pendingId);
$summary = ResourceService::getResourceSummary('handout', $pendingId);
assert_equals(2, (int) RH_DB::get()->query("SELECT download_count FROM handouts_table WHERE id = $pendingId")->fetch()['download_count']);
assert_equals('unit_pending.pdf', $summary['file_name']);

describe('Resource Management: registration scanner dedupe');

$collectionDir = dirname(dirname(__DIR__)) . '/backend/Bookscollection/handouts/2/UnitCourse';
$pdfPath = $collectionDir . '/unit_dedupe.pdf';

it('registers a placed PDF once and skips it on a second scan');
@mkdir($collectionDir, 0777, true);
@touch($pdfPath);
try {
    $first = RegistrationScanner::scan('handout');
    assert_equals(1, $first['inserted']);

    $second = RegistrationScanner::scan('handout');
    assert_equals(0, $second['inserted']);
    assert_true($second['skipped'] >= 1);

    $row = RH_DB::get()->query("SELECT year, course_name, status FROM handouts_table WHERE file_name = 'unit_dedupe.pdf' LIMIT 1")->fetch();
    assert_equals(2, (int) $row['year']);
    assert_equals('approved', $row['status']);
} finally {
    @unlink($pdfPath);
    @rmdir($collectionDir);
    RH_DB::get()->exec("DELETE FROM handouts_table WHERE file_name = 'unit_dedupe.pdf'");
}

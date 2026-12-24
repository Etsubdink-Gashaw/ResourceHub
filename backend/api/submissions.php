<?php
/**
 * Endpoint adapter — /backend/api/submissions.php
 *
 * GET  ?status=pending                    — admin review queue
 * POST {resource_type, resource_id}        — contributor opens a submission
 *      {resource_type, year, course_name, file_name, chapter?}
 *                                          — contributor stages a pending
 *                                            resource and opens a submission
 *      {action: decide, submission_id, decision, rejection_reason?}
 *                                          — admin decision
 *
 * Permissions are enforced here through IAuthorization
 * (PermissionService::requirePermission), never only in React.
 */
require_once dirname(__DIR__) . '/components/common/autoload.php';

RH_Http::cors();
RH_Http::preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'POST') === 'GET') {
    PermissionService::requirePermission('review_submissions');

    $status = isset($_GET['status']) ? $_GET['status'] : 'pending';
    if ($status !== 'pending') {
        RH_Http::error(400, 'Only status=pending is supported');
    }

    $queue = ApprovalService::getPendingQueue();
    RH_Http::json(['count' => count($queue), 'submissions' => $queue], 200);
}

RH_Http::requireMethod('POST');

$data = RH_Http::jsonBody();

// Admin decision path.
if (isset($data['action']) && $data['action'] === 'decide') {
    $reviewerId = PermissionService::requirePermission('review_submissions');

    $submissionId = filter_var($data['submission_id'] ?? '', FILTER_VALIDATE_INT);
    if ($submissionId === false || $submissionId <= 0) {
        RH_Http::error(400, 'Valid submission_id is required');
    }

    $decision = isset($data['decision']) ? (string) $data['decision'] : '';
    $reason   = isset($data['rejection_reason']) ? (string) $data['rejection_reason'] : '';

    $result = ApprovalService::decide($submissionId, $reviewerId, $decision, $reason);
    if (!$result['ok']) {
        RH_Http::error($result['status'], $result['error']);
    }
    RH_Http::json(['success' => true, 'decision' => $decision], 200);
}

// Contributor submission path.
$contributorId = PermissionService::requirePermission('submit_resource');

$type = isset($data['resource_type']) ? (string) $data['resource_type'] : '';
if (!ResourceService::validType($type)) {
    RH_Http::error(400, "resource_type must be 'book' or 'handout'");
}

if (isset($data['resource_id']) && $data['resource_id'] !== '') {
    // Reference an already staged pending resource.
    $resourceId = filter_var($data['resource_id'], FILTER_VALIDATE_INT);
    if ($resourceId === false || $resourceId <= 0) {
        RH_Http::error(400, 'Invalid resource_id');
    }
} else {
    // Stage a pending resource from metadata; the PDF is operator-placed
    // under backend/Bookscollection/pending/ until uploads are built.
    $year = filter_var($data['year'] ?? '', FILTER_VALIDATE_INT);
    if ($year === false || $year < 1 || $year > 6) {
        RH_Http::error(400, 'Valid year is required');
    }

    $courseName = trim((string) ($data['course_name'] ?? ''));
    if ($courseName === '') {
        RH_Http::error(400, 'course_name is required');
    }

    // Canonicalize through the Academic Catalog (ICourseLookup).
    $hit = CourseLookup::findCourseByName($year, $courseName);
    if ($hit !== null) {
        $courseName = $hit['name'];
    }

    $fileName = trim((string) ($data['file_name'] ?? ''));
    if ($fileName === '' || strlen($fileName) > 255) {
        RH_Http::error(400, 'file_name is required');
    }
    if (preg_match('/[\/\\\\]/', $fileName) || strpos($fileName, "\0") !== false) {
        RH_Http::error(400, 'file_name must not contain path separators');
    }

    $chapter = isset($data['chapter']) && $data['chapter'] !== '' ? (int) $data['chapter'] : null;

    $resourceId = PublishingService::createPendingResource($type, $year, $courseName, $fileName, $chapter, $contributorId);
    if ($resourceId === null) {
        RH_Http::error(400, 'Could not stage resource');
    }
}

$result = SubmissionService::createSubmission($contributorId, $type, $resourceId);

if (!$result['ok']) {
    RH_Http::error($result['status'], $result['error']);
}

RH_Http::json(['success' => true, 'submission_id' => $result['submission_id'], 'resource_id' => (int) $resourceId], 201);

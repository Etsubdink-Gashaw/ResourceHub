<?php
/**
 * Approval Workflow — Approval Service
 *
 * Owns decisions. Authorization goes through IAuthorization
 * (PermissionService), publication through IResourcePublishing
 * (PublishingService), and contributor messaging through INotification
 * (NotificationService). No other component's tables are touched.
 */
class ApprovalService {

    /**
     * Pending review queue. Composes resource metadata (via Resource
     * Management lookup) and contributor names (via Identity & Access
     * lookup) in PHP instead of cross-component SQL joins.
     *
     * @return array
     */
    public static function getPendingQueue() {
        $rows = RH_DB::get()->query(
            'SELECT s.id, s.resource_type, s.resource_id, s.contributor_id, s.submitted_at
             FROM submissions s
             WHERE s.status = \'pending\'
             ORDER BY s.submitted_at, s.id'
        )->fetchAll();

        $queue = [];
        foreach ($rows as $row) {
            $resource    = ResourceService::getResourceSummary($row['resource_type'], (int) $row['resource_id']);
            $contributor = AuthService::getUserSummary((int) $row['contributor_id']);

            $queue[] = [
                'submission_id'  => (int) $row['id'],
                'resource_type'  => $row['resource_type'],
                'resource_id'    => (int) $row['resource_id'],
                'file_name'      => $resource ? $resource['file_name'] : null,
                'year'           => $resource ? (int) $resource['year'] : null,
                'course_name'    => $resource ? $resource['course_name'] : null,
                'chapter'        => ($resource && $resource['chapter'] !== null) ? (int) $resource['chapter'] : null,
                'contributor'    => $contributor ? $contributor['username'] : ('user#' . $row['contributor_id']),
                'contributor_id' => (int) $row['contributor_id'],
                'submitted_at'   => $row['submitted_at'],
            ];
        }

        return $queue;
    }

    /**
     * Record an approve/reject decision and coordinate publication and
     * notification through their interfaces.
     *
     * @return array ['ok' => true]
     *               ['ok' => false, 'status' => int, 'error' => string]
     */
    public static function decide($submissionId, $reviewerId, $decision, $rejectionReason = '') {
        // IAuthorization: only admins may review submissions.
        if (!PermissionService::checkPermission((int) $reviewerId, 'review_submissions')) {
            return ['ok' => false, 'status' => 403, 'error' => 'Permission denied'];
        }

        if ($decision !== 'approved' && $decision !== 'rejected') {
            return ['ok' => false, 'status' => 400, 'error' => "decision must be 'approved' or 'rejected'"];
        }

        if ($decision === 'rejected') {
            $rejectionReason = trim((string) $rejectionReason);
            if ($rejectionReason === '') {
                return ['ok' => false, 'status' => 400, 'error' => 'rejection_reason is required when rejecting'];
            }
            if (strlen($rejectionReason) > 500) {
                $rejectionReason = substr($rejectionReason, 0, 497) . '...';
            }
        }

        $stmt = RH_DB::get()->prepare(
            'SELECT id, resource_type, resource_id, contributor_id, status
             FROM submissions WHERE id = ? LIMIT 1'
        );
        $stmt->execute([(int) $submissionId]);
        $submission = $stmt->fetch();

        if (!$submission) {
            return ['ok' => false, 'status' => 404, 'error' => 'Submission not found'];
        }
        if ($submission['status'] !== 'pending') {
            return ['ok' => false, 'status' => 409, 'error' => 'Submission already decided'];
        }

        $pdo = RH_DB::get();

        $decisionStmt = $pdo->prepare(
            'INSERT INTO approval_decisions (submission_id, reviewer_id, decision, rejection_reason)
             VALUES (?, ?, ?, ?)'
        );
        $decisionStmt->execute([
            (int) $submission['id'],
            (int) $reviewerId,
            $decision,
            $decision === 'rejected' ? $rejectionReason : null,
        ]);

        $updateStmt = $pdo->prepare('UPDATE submissions SET status = ? WHERE id = ?');
        $updateStmt->execute([$decision, (int) $submission['id']]);

        $contributorId = (int) $submission['contributor_id'];

        if ($decision === 'approved') {
            // IResourcePublishing: only approved resources become public;
            // also moves the PDF from pending/ into its collection folder.
            PublishingService::publishApprovedResource((int) $submission['resource_id'], $submission['resource_type']);

            // INotification: inform the contributor.
            NotificationService::sendNotification(
                $contributorId,
                'Your submission was approved and is now published.'
            );
        } else {
            // Clean up the pending PDF file so the directory stays tidy.
            $resource = ResourceService::getResourceSummary($submission['resource_type'], (int) $submission['resource_id']);
            if ($resource) {
                PublishingService::deletePendingFile($resource['file_name']);
            }

            NotificationService::sendNotification(
                $contributorId,
                'Your submission was rejected: ' . $rejectionReason
            );
        }

        return ['ok' => true];
    }
}

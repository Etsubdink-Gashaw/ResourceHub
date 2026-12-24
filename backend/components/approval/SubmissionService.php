<?php
/**
 * Approval Workflow — Submission Service
 *
 * Owns the submissions table. Contributors create submissions here;
 * resource records themselves are staged through IResourcePublishing
 * (Resource Management) so this component never writes the resource
 * tables directly.
 */
class SubmissionService {

    /**
     * Create a pending submission for an existing pending resource.
     *
     * @return array ['ok' => true, 'submission_id' => int]
     *               ['ok' => false, 'status' => int, 'error' => string]
     */
    public static function createSubmission($contributorId, $type, $resourceId) {
        if (!ResourceService::validType($type)) {
            return ['ok' => false, 'status' => 400, 'error' => "resource_type must be 'book' or 'handout'"];
        }

        $resourceId = (int) $resourceId;
        $summary = ResourceService::getResourceSummary($type, $resourceId);

        if ($summary === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Resource not found'];
        }

        if ($summary['status'] !== 'pending') {
            return ['ok' => false, 'status' => 409, 'error' => 'Resource is not open for submission (already decided or published)'];
        }

        if ((int) $summary['submitted_by'] !== (int) $contributorId) {
            return ['ok' => false, 'status' => 403, 'error' => 'Resource was not submitted by this contributor'];
        }

        try {
            $stmt = RH_DB::get()->prepare(
                'INSERT INTO submissions (resource_type, resource_id, contributor_id) VALUES (?, ?, ?)'
            );
            $stmt->execute([$type, $resourceId, (int) $contributorId]);
        } catch (Exception $e) {
            // Unique key (resource_type, resource_id) guards open duplicates.
            return ['ok' => false, 'status' => 409, 'error' => 'A submission already exists for this resource'];
        }

        return ['ok' => true, 'submission_id' => (int) RH_DB::get()->lastInsertId()];
    }
}

<?php
/**
 * Approval Workflow — Approval Statistics (IApprovalStatistics provider)
 *
 * Reporting consumes getApprovalStatistics() through this interface and
 * never reads submissions / approval_decisions itself.
 */
class ApprovalStatistics {

    /**
     * IApprovalStatistics: getApprovalStatistics()
     *
     * @return array
     */
    public static function getApprovalStatistics() {
        $pdo = RH_DB::get();

        $byStatus = [];
        foreach ($pdo->query(
            'SELECT status, COUNT(*) AS count FROM submissions GROUP BY status'
        )->fetchAll() as $row) {
            $byStatus[$row['status']] = (int) $row['count'];
        }

        $byReviewer = $pdo->query(
            'SELECT d.reviewer_id, l.username AS reviewer, d.decision, COUNT(*) AS count
             FROM approval_decisions d
             JOIN login l ON l.id = d.reviewer_id
             GROUP BY d.reviewer_id, l.username, d.decision
             ORDER BY l.username, d.decision'
        )->fetchAll();

        $avgRow = $pdo->query(
            'SELECT COALESCE(AVG(TIMESTAMPDIFF(SECOND, s.submitted_at, d.decided_at)), 0) AS avg_seconds
             FROM approval_decisions d
             JOIN submissions s ON s.id = d.submission_id'
        )->fetch();

        $total = $pdo->query('SELECT COUNT(*) AS c FROM submissions')->fetch();

        return [
            'total_submissions'     => (int) $total['c'],
            'by_status'             => [
                'pending'  => isset($byStatus['pending'])  ? $byStatus['pending']  : 0,
                'approved' => isset($byStatus['approved']) ? $byStatus['approved'] : 0,
                'rejected' => isset($byStatus['rejected']) ? $byStatus['rejected'] : 0,
            ],
            'decisions_by_reviewer' => $byReviewer,
            'avg_seconds_to_decision' => round((float) $avgRow['avg_seconds'], 2),
        ];
    }
}

<?php
/**
 * Identity & Access — User Statistics (IUserStatistics provider)
 *
 * Owned exclusively by the Identity & Access component. The Reporting
 * component calls getUserStatistics() through this interface and never
 * reads the login table directly.
 */
class UserStatistics {

    /**
     * IUserStatistics: getUserStatistics()
     *
     * Returns aggregate user data: totals by role, by status, and
     * monthly signup counts for the last 12 months.
     *
     * @return array
     */
    public static function getUserStatistics() {
        $pdo = RH_DB::get();

        $totalRow = $pdo->query('SELECT COUNT(*) AS total FROM login')->fetch();

        $byRole = $pdo->query(
            "SELECT role, COUNT(*) AS count FROM login GROUP BY role"
        )->fetchAll();

        $byStatus = $pdo->query(
            "SELECT status, COUNT(*) AS count FROM login GROUP BY status"
        )->fetchAll();

        $byMonth = $pdo->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS count
             FROM login
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
             GROUP BY month
             ORDER BY month"
        )->fetchAll();

        return [
            'total_users'     => (int) $totalRow['total'],
            'by_role'         => $byRole,
            'by_status'       => $byStatus,
            'signups_by_month' => $byMonth,
        ];
    }
}

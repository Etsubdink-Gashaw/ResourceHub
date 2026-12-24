<?php
/**
 * Resource Management — Resource Statistics (IResourceStatistics provider)
 *
 * Reporting consumes getResourceStatistics() through this interface and
 * never aggregates books_table / handouts_table itself.
 */
class ResourceStatistics {

    /**
     * IResourceStatistics: getResourceStatistics()
     *
     * @return array
     */
    public static function getResourceStatistics() {
        $pdo = RH_DB::get();

        $totals = [];
        foreach (['books_table' => 'book', 'handouts_table' => 'handout'] as $table => $type) {
            $totals[$type] = [
                'total' => (int) $pdo->query("SELECT COUNT(*) AS c FROM $table")->fetch()['c'],
                'approved' => (int) $pdo->query("SELECT COUNT(*) AS c FROM $table WHERE status = 'approved'")->fetch()['c'],
                'pending'  => (int) $pdo->query("SELECT COUNT(*) AS c FROM $table WHERE status = 'pending'")->fetch()['c'],
                'rejected' => (int) $pdo->query("SELECT COUNT(*) AS c FROM $table WHERE status = 'rejected'")->fetch()['c'],
                'downloads' => (int) $pdo->query("SELECT COALESCE(SUM(download_count), 0) AS c FROM $table")->fetch()['c'],
            ];
        }

        $byYear = [];
        foreach (['books_table' => 'book', 'handouts_table' => 'handout'] as $table => $type) {
            $rows = $pdo->query(
                "SELECT year, COUNT(*) AS count FROM $table WHERE status = 'approved' GROUP BY year ORDER BY year"
            )->fetchAll();
            foreach ($rows as $row) {
                $byYear[(int) $row['year']][$type] = (int) $row['count'];
            }
        }
        $years = [];
        ksort($byYear);
        foreach ($byYear as $year => $counts) {
            $years[] = [
                'year'    => $year,
                'books'   => isset($counts['book']) ? $counts['book'] : 0,
                'handouts' => isset($counts['handout']) ? $counts['handout'] : 0,
            ];
        }

        $topDownloads = $pdo->query(
            "SELECT 'book' AS type, id, file_name, course_name, year, download_count FROM books_table
             UNION ALL
             SELECT 'handout' AS type, id, file_name, course_name, year, download_count FROM handouts_table
             ORDER BY download_count DESC, file_name LIMIT 10"
        )->fetchAll();

        // Approved resource counts keyed by catalog course name; Reporting
        // merges these into academic report breakdowns through this interface.
        $byCourse = [];
        foreach (['books_table', 'handouts_table'] as $table) {
            $rows = $pdo->query(
                "SELECT course_name, COUNT(*) AS count FROM $table WHERE status = 'approved' GROUP BY course_name"
            )->fetchAll();
            foreach ($rows as $row) {
                $key = $row['course_name'];
                $byCourse[$key] = ($byCourse[$key] ?? 0) + (int) $row['count'];
            }
        }

        return [
            'books'    => $totals['book'],
            'handouts' => $totals['handout'],
            'approved_by_year' => $years,
            'approved_by_course' => $byCourse,
            'top_downloads'    => $topDownloads,
        ];
    }
}

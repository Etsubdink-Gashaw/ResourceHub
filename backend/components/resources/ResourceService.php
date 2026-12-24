<?php
/**
 * Resource Management — Resource Service
 *
 * Owns every query against books_table / handouts_table. Books and
 * handouts are two resource types inside this one component. Public
 * listing and search only ever return approved resources; download
 * delivery is gated on the same status column.
 */
class ResourceService {

    /** @return string|null Table name for a resource type. */
    private static function tableFor($type) {
        if ($type === 'book')   return 'books_table';
        if ($type === 'handout') return 'handouts_table';
        return null;
    }

    public static function validType($type) {
        return self::tableFor($type) !== null;
    }

    /**
     * List resource metadata filtered by year and/or course name.
     * Only approved resources are returned.
     *
     * @param  string      $type       'book' or 'handout'
     * @param  int|null    $year
     * @param  string|null $courseName Exact catalog course name filter
     * @return array
     */
    public static function listResources($type, $year = null, $courseName = null) {
        $table = self::tableFor($type);
        if ($table === null) {
            return [];
        }

        $sql    = "SELECT id, file_name, year, course_name, chapter, file_size, download_count
                   FROM $table WHERE status = 'approved'";
        $params = [];

        if ($year !== null && $year !== '') {
            $sql .= ' AND year = ?';
            $params[] = (int) $year;
        }
        if ($courseName !== null && $courseName !== '') {
            $sql .= ' AND course_name = ?';
            $params[] = $courseName;
        }
        $sql .= ' ORDER BY year, course_name, chapter, file_name';

        $stmt = RH_DB::get()->prepare($sql);
        $stmt->execute($params);

        return array_map(function ($row) use ($type) {
            return self::shape($row, $type);
        }, $stmt->fetchAll());
    }

    /**
     * Search resources by course name (fuzzy LIKE), optionally by chapter.
     * Returns every approved match, not a single arbitrary row.
     *
     * @return array
     */
    public static function findByCourse($type, $courseName, $chapter = null) {
        $table = self::tableFor($type);
        if ($table === null) {
            return [];
        }

        $sql    = "SELECT id, file_name, file_path, year, course_name, chapter, file_size, download_count
                   FROM $table WHERE status = 'approved' AND course_name LIKE ?";
        $params = ['%' . str_replace(' ', '%', trim((string) $courseName)) . '%'];

        if ($chapter !== null && $chapter !== '') {
            $sql .= ' AND chapter = ?';
            $params[] = (int) $chapter;
        }
        $sql .= ' ORDER BY year, course_name, chapter, file_name LIMIT 100';

        $stmt = RH_DB::get()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** Approved resource lookup by file name (books download endpoint). */
    public static function findApprovedByName($type, $fileName) {
        $table = self::tableFor($type);
        if ($table === null) {
            return null;
        }

        $stmt = RH_DB::get()->prepare(
            "SELECT id, file_name, file_path, status FROM $table
             WHERE file_name = ? AND status = 'approved' LIMIT 1"
        );
        $stmt->execute([trim((string) $fileName)]);
        return $stmt->fetch() ?: null;
    }

    /** Approved resource lookup by id (handout download endpoint). */
    public static function findApprovedById($type, $id) {
        $table = self::tableFor($type);
        if ($table === null) {
            return null;
        }

        $stmt = RH_DB::get()->prepare(
            "SELECT id, file_name, file_path, status FROM $table
             WHERE id = ? AND status = 'approved' LIMIT 1"
        );
        $stmt->execute([(int) $id]);
        return $stmt->fetch() ?: null;
    }

    /** Record one completed download. */
    public static function incrementDownload($type, $id) {
        $table = self::tableFor($type);
        if ($table === null) {
            return;
        }
        $stmt = RH_DB::get()->prepare("UPDATE $table SET download_count = download_count + 1 WHERE id = ?");
        $stmt->execute([(int) $id]);
    }

    /** Distinct course names that currently have approved resources. */
    public static function availableCourseNames($type) {
        $table = self::tableFor($type);
        if ($table === null) {
            return [];
        }
        return RH_DB::get()->query(
            "SELECT DISTINCT course_name FROM $table WHERE status = 'approved' ORDER BY course_name"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Cross-component lookup consumed by the Approval Workflow:
     * resource summary for review screens and submission validation,
     * including submission ownership. Path details stay internal.
     */
    public static function getResourceSummary($type, $id) {
        $table = self::tableFor($type);
        if ($table === null) {
            return null;
        }
        $stmt = RH_DB::get()->prepare(
            "SELECT id, file_name, year, course_name, chapter, status, submitted_by
             FROM $table WHERE id = ? LIMIT 1"
        );
        $stmt->execute([(int) $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private static function shape($row, $type) {
        return [
            'id'             => (int) $row['id'],
            'type'           => $type,
            'file_name'      => $row['file_name'],
            'year'           => (int) $row['year'],
            'course_name'    => $row['course_name'],
            'chapter'        => $row['chapter'] === null ? null : (int) $row['chapter'],
            'file_size_mb'   => $row['file_size'] === null ? null : (float) $row['file_size'],
            'download_count' => (int) $row['download_count'],
        ];
    }
}

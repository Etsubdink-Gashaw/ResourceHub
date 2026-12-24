<?php
/**
 * Academic Catalog — Catalog Service
 *
 * Owns all SQL against departments/courses and builds the academic
 * structure other components and the frontend consume. Resource
 * Management resolves course metadata through ICourseLookup
 * (CourseLookup) instead of querying these tables itself.
 */
class CatalogService {

    /** @return PDO */
    private static function pdo() {
        return RH_DB::get();
    }

    /**
     * Full academic structure:
     * [{department, years: [{year, semesters: [{semester, course_count, courses: [{id, name}]}]}]}]
     *
     * @return array
     */
    public static function getFullStructure() {
        $rows = self::pdo()->query(
            'SELECT d.id AS department_id, d.name AS department,
                    c.id AS course_id, c.name AS course_name,
                    c.year, c.semester
             FROM departments d
             JOIN courses c ON c.department_id = d.id
             ORDER BY d.name, c.year, c.semester, c.name'
        )->fetchAll();

        $structure = [];

        foreach ($rows as $row) {
            $department = $row['department'];
            $year       = (int) $row['year'];
            $semester   = (int) $row['semester'];

            if (!isset($structure[$department])) {
                $structure[$department] = [];
            }
            if (!isset($structure[$department][$year])) {
                $structure[$department][$year] = [];
            }
            if (!isset($structure[$department][$year][$semester])) {
                $structure[$department][$year][$semester] = [];
            }

            $structure[$department][$year][$semester][] = [
                'id'   => (int) $row['course_id'],
                'name' => $row['course_name'],
            ];
        }

        $result = [];
        foreach ($structure as $department => $years) {
            $yearList = [];
            ksort($years);
            foreach ($years as $year => $semesters) {
                ksort($semesters);
                $semesterList = [];
                foreach ($semesters as $semester => $courses) {
                    $semesterList[] = [
                        'semester'     => $semester,
                        'course_count' => count($courses),
                        'courses'      => $courses,
                    ];
                }
                $yearList[] = ['year' => $year, 'semesters' => $semesterList];
            }
            $result[] = ['department' => $department, 'years' => $yearList];
        }

        return $result;
    }

    /**
     * Courses for one academic year:
     * [{semester, course_count, courses: [{id, name}]}]
     *
     * @param  int $year
     * @return array
     */
    public static function getCoursesByYear($year) {
        $year = (int) $year;
        foreach (self::getFullStructure() as $department) {
            foreach ($department['years'] as $yearBlock) {
                if ($yearBlock['year'] === $year) {
                    return $yearBlock['semesters'];
                }
            }
        }
        return [];
    }
}

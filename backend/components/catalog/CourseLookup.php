<?php
/**
 * Academic Catalog — Course Lookup (ICourseLookup provider)
 *
 * The Resource Management registration scanner resolves folder-derived
 * course names through these operations instead of owning catalog data.
 */
class CourseLookup {

    /** Normalize a course name for fuzzy comparison. */
    private static function normalize($name) {
        $name = strtolower(trim((string) $name));
        $name = preg_replace('/[^a-z0-9]+/', '', $name);
        return $name;
    }

    /** Initials of a catalog course name (e.g. "Internet Programming 2" -> "ip2"). */
    private static function initials($name) {
        $tokens = preg_split('/[^a-z0-9]+/i', strtolower(trim((string) $name)));
        $initials = '';
        foreach ($tokens as $token) {
            if ($token !== '') {
                $initials .= $token[0];
            }
        }
        return $initials;
    }

    /**
     * Similarity score (0..1) between a raw probe name and a catalog name.
     * Handles scanner/frontend variants such as "DiscreteMaths",
     * "FundamentalC", and "IPII".
     */
    private static function score($probe, $candidateName) {
        $needle     = self::normalize($probe);
        $candidate  = self::normalize($candidateName);
        $initials   = self::initials($candidateName);

        if ($needle === '' || $candidate === '') {
            return 0.0;
        }
        if ($needle === $candidate) {
            return 1.0;
        }

        $score = 0.0;

        if (strpos($candidate, $needle) !== false || strpos($needle, $candidate) !== false) {
            $score = 0.8;
        }

        similar_text($needle, $candidate, $percent);
        $score = max($score, ($percent / 100) * 0.9);

        if ($initials !== '' && (strpos($needle, $initials) === 0 || strpos($initials, $needle) === 0)) {
            $score = max($score, 0.7);
        }

        // Alpha-only initials (drops trailing digits): "ip2" -> "ip".
        $alphaInitials = preg_replace('/[^a-z]/', '', $initials);
        if (strlen($alphaInitials) >= 2 && strpos($needle, $alphaInitials) === 0) {
            $score = max($score, 0.7);
        }

        // Shared six-character prefix: "fundamentalc..." matches
        // "fundamentalsofprogrammingc..." strongly.
        if (strlen($needle) >= 6 && strpos($candidate, substr($needle, 0, 6)) === 0) {
            $score = max($score, 0.75);
        }

        // Roman-numeral suffix: "IPII" resolves to the "... 2" course
        // rather than the equal-initials "... 1" course.
        if (preg_match('/^(.*?)(iii|ii|iv)$/i', $probe, $roman)) {
            $map = ['iii' => '3', 'ii' => '2', 'iv' => '4'];
            $digit = $map[strtolower($roman[2])];
            $stem  = self::normalize($roman[1]);
            $stemInInitials = strpos($alphaInitials, $stem) === 0;
            if ($stem !== '' && ($stemInInitials || strpos($candidate, $stem) !== false) && substr($candidate, -1) === $digit) {
                $score = max($score, 0.85);
            }
        }

        return $score;
    }

    /**
     * ICourseLookup: getCourseDetails(courseId)
     *
     * @param  int $courseId
     * @return array|null  {id, name, department_id, department, year, semester}
     */
    public static function getCourseDetails($courseId) {
        $stmt = RH_DB::get()->prepare(
            'SELECT c.id, c.name, c.department_id, d.name AS department, c.year, c.semester
             FROM courses c
             JOIN departments d ON d.id = c.department_id
             WHERE c.id = ? LIMIT 1'
        );
        $stmt->execute([(int) $courseId]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        return [
            'id'            => (int) $row['id'],
            'name'          => $row['name'],
            'department_id' => (int) $row['department_id'],
            'department'    => $row['department'],
            'year'          => (int) $row['year'],
            'semester'      => (int) $row['semester'],
        ];
    }

    /**
     * ICourseLookup (extended): findCourseByName(year, name)
     *
     * Resolves scanner/frontend-derived names such as "DiscreteMaths" or
     * "FundamentalC" to the canonical catalog row for that year. Exact
     * normalized match first, then containment match, then SQL LIKE.
     *
     * @param  int    $year
     * @param  string $name
     * @return array|null
     */
    public static function findCourseByName($year, $name) {
        $year = (int) $year;

        $stmt = RH_DB::get()->prepare(
            'SELECT c.id, c.name, c.department_id, d.name AS department, c.year, c.semester
             FROM courses c
             JOIN departments d ON d.id = c.department_id
             WHERE c.year = ?
             ORDER BY c.semester, c.name'
        );
        $stmt->execute([$year]);
        $rows = $stmt->fetchAll();

        $needle = self::normalize($name);
        if ($needle === '') {
            return null;
        }

        // Rank every course of that year; accept only a strong match
        // (>= 0.5) so probes from the wrong year resolve to null rather
        // than to an unrelated course. First best wins ties.
        $best = null;
        $bestScore = 0.50;
        foreach ($rows as $row) {
            $s = self::score($name, $row['name']);
            if ($s > $bestScore) {
                $best = $row;
                $bestScore = $s;
                if ($s === 1.0) {
                    break;
                }
            }
        }

        return $best ? self::shape($best) : null;
    }

    private static function shape($row) {
        return [
            'id'            => (int) $row['id'],
            'name'          => $row['name'],
            'department_id' => (int) $row['department_id'],
            'department'    => $row['department'],
            'year'          => (int) $row['year'],
            'semester'      => (int) $row['semester'],
        ];
    }
}

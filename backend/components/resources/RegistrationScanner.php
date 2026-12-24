<?php
/**
 * Resource Management — Registration Scanner
 *
 * Single shared routine that registers PDFs found under
 * backend/Bookscollection/{bigBooks,handouts} into the resource tables.
 * Replaces the previously duplicated books.php / handouts.php scanners.
 * Course metadata is canonicalized through ICourseLookup
 * (Academic Catalog) instead of folder names being authoritative.
 */
class RegistrationScanner {

    private static $collectionRoots = [
        'book'    => 'Bookscollection/bigBooks',
        'handout' => 'Bookscollection/handouts',
    ];

    private static $yearMap = [
        'firstyear'  => 1, 'secondyear' => 2, 'thirdyear'  => 3, 'fourthyear' => 4, 'fifthyear' => 5,
        '1styear'    => 1, '2ndyear'    => 2, '3rdyear'   => 3, '4thyear'   => 4, '5thyear'  => 5,
        'year1'       => 1, 'year2'      => 2, 'year3'     => 3, 'year4'     => 4, 'year5'    => 5,
    ];

    /** Recursively collect PDF paths under a directory. */
    private static function collectPdfs($dir) {
        $found = [];
        if (!is_dir($dir)) {
            return $found;
        }
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $found = array_merge($found, self::collectPdfs($path));
            } elseif (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf') {
                $found[] = $path;
            }
        }
        return $found;
    }

    /** Extract chapter number from a handout file name, if present. */
    private static function extractChapter($fileName) {
        if (preg_match('/Ch[-\s]*(\d+)/i', $fileName, $m))  return (int) $m[1];
        if (preg_match('/Chapter[-\s]*(\d+)/i', $fileName, $m)) return (int) $m[1];
        return null;
    }

    /** Normalize a folder-derived course label. */
    private static function cleanCourseName($raw) {
        $name = ucwords(str_replace(['_', '-', '%20'], ' ', $raw));
        return preg_replace('/[^a-zA-Z0-9\s]/', '', $name);
    }

    /**
     * Scan one resource type's collection and register every new PDF.
     * Operator-run registration marks resources approved (trusted path);
     * contributor submissions enter as pending instead.
     *
     * @param  string $type 'book' or 'handout'
     * @return array  ['inserted' => int, 'skipped' => int]
     */
    public static function scan($type) {
        // backend/ lives two levels above this component directory.
        $root = dirname(dirname(__DIR__)) . '/' . self::$collectionRoots[$type];
        $table = $type === 'book' ? 'books_table' : 'handouts_table';
        $pdo = RH_DB::get();

        $insertSql = "INSERT INTO $table
                        (file_name, file_path, year, course_name, chapter, file_size, status, submitted_by)
                      VALUES (?, ?, ?, ?, ?, ?, 'approved', NULL)";
        $stmt = $pdo->prepare($insertSql);

        $inserted = 0;
        $skipped  = 0;

        foreach (self::collectPdfs($root) as $path) {
            $fileName = basename($path);
            $sizeMb   = round(@filesize($path) / (1024 * 1024), 2);

            // Duplicate prevention by file name.
            $check = $pdo->prepare("SELECT id FROM $table WHERE file_name = ?");
            $check->execute([$fileName]);
            if ($check->fetch()) {
                echo "Skipping duplicate: $fileName\n";
                $skipped++;
                continue;
            }

            // Derive year and course label from the folder structure.
            $normalized = preg_replace('#/+#', '/', str_replace('\\', '/', $path));
            $relative  = str_replace(preg_replace('#/+#', '/', str_replace('\\', '/', $root)) . '/', '', $normalized);
            $parts     = explode('/', $relative);

            $year = null;
            $courseName = null;
            foreach ($parts as $i => $part) {
                $lower = strtolower(trim($part));
                if (isset(self::$yearMap[$lower])) {
                    $year = self::$yearMap[$lower];
                } elseif (preg_match('/^(?:y)?(\d)$/i', $lower, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 5) {
                    // Bare numeric year folders such as "2/".
                    $year = (int) $m[1];
                } else {
                    continue;
                }
                if (isset($parts[$i + 1])) {
                    $courseName = self::cleanCourseName($parts[$i + 1]);
                }
                break;
            }
            if ($year === null) {
                foreach ($parts as $part) {
                    if (preg_match('/y(\d)/i', $part, $m)) {
                        $year = (int) $m[1];
                        break;
                    }
                }
            }

            // Canonicalize the course label through the Academic Catalog.
            if ($year !== null && $courseName !== null) {
                $hit = CourseLookup::findCourseByName($year, $courseName);
                if ($hit !== null) {
                    $courseName = $hit['name'];
                }
            }

            $chapter = $type === 'handout' ? self::extractChapter($fileName) : null;

            try {
                $stmt->execute([$fileName, $normalized, $year, $courseName, $chapter, $sizeMb]);
                echo "Inserted: $fileName (Year: " . ($year ?? 'NULL') . ", Course: " . ($courseName ?? 'NULL') . ")\n";
                $inserted++;
            } catch (Exception $e) {
                echo "Error inserting $fileName: " . $e->getMessage() . "\n";
            }
        }

        return ['inserted' => $inserted, 'skipped' => $skipped];
    }
}

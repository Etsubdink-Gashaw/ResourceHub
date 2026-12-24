<?php
/**
 * Resource Management — Publishing Service (IResourcePublishing provider)
 *
 * The Approval Workflow component publishes or stages resources through
 * this interface only; it never writes books_table / handouts_table
 * directly.
 */
class PublishingService {

    private static function tableFor($type) {
        if ($type === 'book')     return 'books_table';
        if ($type === 'handout')  return 'handouts_table';
        return null;
    }

    /**
     * IResourcePublishing: publishApprovedResource(resourceId, type)
     *
     * Moves an existing resource record into public availability by
     * setting status = 'approved'. Idempotent; returns false when the
     * resource does not exist.
     *
     * @return bool
     */
    public static function publishApprovedResource($resourceId, $type) {
        $table = self::tableFor($type);
        if ($table === null) {
            return false;
        }

        $stmt = RH_DB::get()->prepare("SELECT id FROM $table WHERE id = ? LIMIT 1");
        $stmt->execute([(int) $resourceId]);
        if (!$stmt->fetch()) {
            return false;
        }

        $update = RH_DB::get()->prepare("UPDATE $table SET status = 'approved' WHERE id = ?");
        $update->execute([(int) $resourceId]);
        return true;
    }

    /**
     * IResourcePublishing (extended): createPendingResource(...)
     *
     * Registers contributor-submitted resource metadata as a pending row.
     * The PDF itself is staged by the operator under
     * backend/Bookscollection/pending/ until application-based upload
     * lands. Returns the new resource id, or null on invalid input.
     */
    public static function createPendingResource($type, $year, $courseName, $fileName, $chapter, $submittedBy) {
        $table = self::tableFor($type);
        if ($table === null) {
            return null;
        }

        $fileName = trim((string) $fileName);
        if ($fileName === '' || strlen($fileName) > 255) {
            return null;
        }

        $stmt = RH_DB::get()->prepare(
            "INSERT INTO $table
               (file_name, file_path, year, course_name, chapter, file_size, status, submitted_by)
             VALUES (?, ?, ?, ?, ?, NULL, 'pending', ?)"
        );
        $stmt->execute([
            $fileName,
            'Bookscollection/pending/' . $fileName,
            (int) $year,
            trim((string) $courseName),
            ($chapter === null || $chapter === '') ? null : (int) $chapter,
            (int) $submittedBy,
        ]);

        return (int) RH_DB::get()->lastInsertId();
    }
}

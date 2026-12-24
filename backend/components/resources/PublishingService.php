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
     * Sets status = 'approved' and moves the PDF from pending/ into the
     * appropriate collection folder (bigBooks/ for books, handouts/ for
     * handouts). Idempotent — if the file is already in its collection
     * folder (operator-registered resource) the move is skipped safely.
     * Returns false when the resource does not exist.
     *
     * @return bool
     */
    public static function publishApprovedResource($resourceId, $type) {
        $table = self::tableFor($type);
        if ($table === null) {
            return false;
        }

        $stmt = RH_DB::get()->prepare("SELECT id, file_name, file_path FROM $table WHERE id = ? LIMIT 1");
        $stmt->execute([(int) $resourceId]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }

        // Move the PDF from pending/ into its collection folder when it was
        // submitted through the upload endpoint (path contains 'pending/').
        $backendDir = dirname(dirname(__DIR__));
        $collection = $type === 'book' ? 'bigBooks' : 'handouts';
        $collectionDir = $backendDir . '/Bookscollection/' . $collection . '/';
        $pendingPath   = $backendDir . '/Bookscollection/pending/' . $row['file_name'];

        $newPath = null;
        if (is_file($pendingPath)) {
            if (!is_dir($collectionDir)) {
                mkdir($collectionDir, 0755, true);
            }
            $dest = $collectionDir . $row['file_name'];
            if (rename($pendingPath, $dest)) {
                $newPath = 'Bookscollection/' . $collection . '/' . $row['file_name'];
            }
        }

        $update = RH_DB::get()->prepare(
            $newPath !== null
                ? "UPDATE $table SET status = 'approved', file_path = ? WHERE id = ?"
                : "UPDATE $table SET status = 'approved' WHERE id = ?"
        );
        if ($newPath !== null) {
            $update->execute([$newPath, (int) $resourceId]);
        } else {
            $update->execute([(int) $resourceId]);
        }

        return true;
    }

    /**
     * Delete a pending PDF when its submission is rejected.
     * Called by ApprovalService; Resource Management owns the file paths.
     *
     * @return void
     */
    public static function deletePendingFile($fileName) {
        $fileName = basename((string) $fileName);
        if ($fileName === '' || $fileName === '.') {
            return;
        }
        $path = dirname(dirname(__DIR__)) . '/Bookscollection/pending/' . $fileName;
        if (is_file($path)) {
            @unlink($path);
        }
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

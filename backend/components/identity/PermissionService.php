<?php
/**
 * Identity & Access — Permission Service (IAuthorization provider)
 *
 * Maps user roles to permissions and enforces access on requests.
 * Callers in other components (Approval Workflow, Reporting) must call
 * checkPermission() through this class rather than reading login rows
 * directly — that is the IAuthorization contract.
 *
 * Permission strings:
 *   'download'           — view and download approved resources (all roles)
 *   'submit_resource'    — contributor, admin
 *   'review_submissions' — admin
 *   'view_reports'       — admin
 */
class PermissionService {

    private static $map = [
        'admin'       => ['download', 'submit_resource', 'review_submissions', 'view_reports'],
        'contributor' => ['download', 'submit_resource'],
        'student'     => ['download'],
    ];

    /**
     * IAuthorization: checkPermission(userId, permission)
     *
     * Loads the user's role and status from the database and resolves
     * the permission. Returns false for unknown users or inactive accounts.
     *
     * @param  int    $userId
     * @param  string $permission
     * @return bool
     */
    public static function checkPermission($userId, $permission) {
        try {
            $pdo  = RH_DB::get();
            $stmt = $pdo->prepare('SELECT role, status FROM login WHERE id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $user = $stmt->fetch();
        } catch (Exception $e) {
            return false;
        }

        if (!$user) {
            return false;
        }

        if ($user['status'] !== 'active') {
            return false;
        }

        $role = $user['role'];
        return isset(self::$map[$role]) && in_array($permission, self::$map[$role], true);
    }

    /**
     * Extract the Bearer token from the current HTTP request, verify it,
     * confirm the required permission, and return the uid on success.
     * Calls RH_Http::error(401 or 403) and exits on any failure.
     *
     * @param  string $permission
     * @return int    Authenticated user id
     */
    public static function requirePermission($permission) {
        $token = RH_Http::bearerToken();

        if ($token === null) {
            RH_Http::error(401, 'Authentication required');
        }

        $claims = TokenService::verify($token);

        if ($claims === null) {
            RH_Http::error(401, 'Invalid or expired token');
        }

        $uid = (int) ($claims['uid'] ?? 0);

        if ($uid <= 0 || !self::checkPermission($uid, $permission)) {
            RH_Http::error(403, 'Permission denied');
        }

        return $uid;
    }

    /**
     * Same as requirePermission but returns the full claims array.
     * Useful when callers also need the role or other token claims.
     *
     * @param  string $permission
     * @return array  ['uid' => int, 'role' => string, ...]
     */
    public static function requirePermissionWithClaims($permission) {
        $token = RH_Http::bearerToken();

        if ($token === null) {
            RH_Http::error(401, 'Authentication required');
        }

        $claims = TokenService::verify($token);

        if ($claims === null) {
            RH_Http::error(401, 'Invalid or expired token');
        }

        $uid = (int) ($claims['uid'] ?? 0);

        if ($uid <= 0 || !self::checkPermission($uid, $permission)) {
            RH_Http::error(403, 'Permission denied');
        }

        return $claims;
    }
}

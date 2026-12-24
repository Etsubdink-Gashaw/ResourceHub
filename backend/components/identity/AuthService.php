<?php
/**
 * Identity & Access — Auth Service
 *
 * Owns registration and credential verification. The existing signup.php
 * and login.php scripts delegate to this class so business logic lives in
 * one place, the endpoint scripts stay thin, and the fix for the always-
 * success login bug is applied here rather than scattered across files.
 */
class AuthService {

    /**
     * Verify login credentials and return a bearer token on success.
     *
     * Returns:
     *   ['ok' => true, 'token' => string, 'user' => [id, username, email, role]]
     *   ['ok' => false, 'error' => string]
     *
     * No success response is ever returned when the credentials are wrong
     * (this fixes the always-success bug in the original login.php).
     *
     * @param string $username
     * @param string $email
     * @param string $password  Plain-text password to verify
     * @return array
     */
    public static function login($username, $email, $password) {
        $username = trim($username);
        $email    = trim($email);

        if ($username === '' || $email === '' || $password === '') {
            return ['ok' => false, 'error' => 'All fields are required!'];
        }

        $pdo  = RH_DB::get();
        $stmt = $pdo->prepare('SELECT * FROM login WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['ok' => false, 'error' => 'Invalid username!'];
        }

        if ($row['email'] !== $email) {
            return ['ok' => false, 'error' => 'Invalid email!'];
        }

        if (!password_verify($password, $row['password'])) {
            return ['ok' => false, 'error' => 'Invalid password!'];
        }

        if ($row['status'] === 'inactive') {
            return ['ok' => false, 'error' => 'Account is inactive.'];
        }

        $token = TokenService::issue(['uid' => (int) $row['id'], 'role' => $row['role']]);

        return [
            'ok'    => true,
            'token' => $token,
            'user'  => [
                'id'       => (int) $row['id'],
                'username' => $row['username'],
                'email'    => $row['email'],
                'role'     => $row['role'],
            ],
        ];
    }

    /**
     * Cross-component lookup consumed by the Approval Workflow queue:
     * public account summary without exposing password hashes.
     */
    public static function getUserSummary($userId) {
        $stmt = RH_DB::get()->prepare(
            'SELECT id, username, email, role, status FROM login WHERE id = ? LIMIT 1'
        );
        $stmt->execute([(int) $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Register a new account.
     *
     * Always assigns the 'student' role (clients cannot choose their role).
     *
     * Returns:
     *   ['ok' => true,  'message' => string]
     *   ['ok' => false, 'error'   => string]
     *
     * @param string $username
     * @param string $email
     * @param string $password
     * @param string $confirmPassword
     * @return array
     */
    public static function signup($username, $email, $password, $confirmPassword) {
        $username = trim($username);
        $email    = trim($email);

        if (strlen($username) < 3) {
            return ['ok' => false, 'error' => 'Username must be at least 3 characters'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Invalid email format'];
        }
        if (strlen($password) < 8) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters'];
        }
        if ($password !== $confirmPassword) {
            return ['ok' => false, 'error' => 'Passwords do not match'];
        }

        $pdo = RH_DB::get();

        // Duplicate email check
        $stmt = $pdo->prepare('SELECT id FROM login WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            return ['ok' => false, 'error' => 'Email already registered'];
        }

        // Duplicate username check (backed by uq_username index from schema.sql)
        $stmt = $pdo->prepare('SELECT id FROM login WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            return ['ok' => false, 'error' => 'Username already taken'];
        }

        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt   = $pdo->prepare('INSERT INTO login (username, email, password, role, status) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$username, $email, $hashed, 'student', 'active']);

        return ['ok' => true, 'message' => 'Signup successful'];
    }
}

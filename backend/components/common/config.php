<?php
/**
 * Runtime configuration for all ResourceHub backend components.
 *
 * Merges the untracked backend/db_config.php (database credentials)
 * with component-level settings. Secrets come from the environment
 * (RH_JWT_SECRET) with a development-only fallback; no real secret is
 * ever committed to the repository.
 */
function rh_config() {
    static $config = null;

    if ($config === null) {
        $db = require dirname(dirname(__DIR__)) . '/db_config.php';

        $secret = getenv('RH_JWT_SECRET');
        if ($secret === false || $secret === '') {
            $secret = 'resourcehub-dev-secret-change-me';
        }

        // RH_DB_NAME lets the test harness point every component at the
        // disposable resourcehub_test database without touching credentials.
        $testDbName = getenv('RH_DB_NAME');

        $config = [
            'db' => [
                'host'     => isset($db['host']) ? $db['host'] : 'localhost',
                'dbname'   => ($testDbName !== false && $testDbName !== '')
                    ? $testDbName
                    : (isset($db['dbname']) ? $db['dbname'] : 'resourcehub'),
                'username' => isset($db['username']) ? $db['username'] : 'root',
                'password' => isset($db['password']) ? $db['password'] : '',
            ],
            'jwt_secret'      => $secret,
            'token_ttl'       => 3600,
            // CORS allowlist: add production origins here.
            'allowed_origins' => ['http://localhost:3000', 'http://localhost'],
        ];
    }

    return $config;
}

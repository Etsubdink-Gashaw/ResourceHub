<?php

function rh_config() {
    static $config = null;

    if ($config === null) {
        $db = require dirname(dirname(__DIR__)) . '/db_config.php';

        $secret = getenv('RH_JWT_SECRET');
        if ($secret === false || $secret === '') {
            $secret = 'resourcehub-dev-secret-change-me';
        }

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
            'allowed_origins' => [
            'https://resource-hub-pink.vercel.app',
            'https://resource-hub-dn9t.vercel.app',
            'http://localhost:3000',
            'http://localhost',
        ],
        ];
    }

    return $config;
}

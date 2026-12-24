<?php
/**
 * Shared PDO connection factory.
 *
 * Every component obtains its database handle through RH_DB::get()
 * so connection settings live in exactly one place. Components keep
 * ownership of their own tables; this class owns no business logic.
 */
class RH_DB {
    /** @var PDO|null */
    private static $pdo = null;

    /** @return PDO */
    public static function get() {
        if (self::$pdo === null) {
            $config = rh_config();
            $db = $config['db'];

            self::$pdo = new PDO(
                'mysql:host=' . $db['host'] . ';dbname=' . $db['dbname'] . ';charset=utf8mb4',
                $db['username'],
                $db['password'],
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );
        }

        return self::$pdo;
    }
}

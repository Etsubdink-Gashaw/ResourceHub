<?php
/**
 * ResourceHub component autoloader.
 *
 * Resolves component class names (AuthService, TokenService,
 * ResourceService, ...) to backend/components/<Component>/<Class>.php,
 * plus the shortened common-layer file names (db.php, http.php) via a
 * small alias map. Registered once; reused by endpoints and tests.
 */
spl_autoload_register(function ($class) {
    static $dirs = null;

    if ($dirs === null) {
        // Component classes live in sibling directories of common/
        // (identity/, catalog/, resources/, approval/, notification/,
        // reporting/), possibly nested one level deeper (Export/).
        $base = dirname(__DIR__);
        $dirs = [__DIR__, $base];

        foreach (glob($base . '/*', GLOB_ONLYDIR) as $dir) {
            $dirs[] = $dir;
            foreach (glob($dir . '/*', GLOB_ONLYDIR) as $nested) {
                $dirs[] = $nested;
                foreach (glob($nested . '/*', GLOB_ONLYDIR) as $deeper) {
                    $dirs[] = $deeper;
                }
            }
        }
    }

    foreach ($dirs as $dir) {
        $file = $dir . '/' . $class . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }

    // Common-layer classes use shortened file names.
    $aliases = [
        'RH_DB'   => __DIR__ . '/db.php',
        'RH_Http' => __DIR__ . '/http.php',
    ];

    if (isset($aliases[$class]) && is_file($aliases[$class])) {
        require $aliases[$class];
    }
});

require_once __DIR__ . '/config.php';

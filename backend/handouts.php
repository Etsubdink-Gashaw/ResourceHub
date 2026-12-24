<?php
/**
 * Operator-run registration script — handouts.
 *
 * Thin adapter over the Resource Management RegistrationScanner.
 * Opens in a browser or CLI; prints one line per registered/skipped file.
 */
require_once __DIR__ . '/components/common/autoload.php';

RH_Http::preflight();

$result = RegistrationScanner::scan('handout');
echo "Done. Inserted {$result['inserted']}, skipped {$result['skipped']}.\n";

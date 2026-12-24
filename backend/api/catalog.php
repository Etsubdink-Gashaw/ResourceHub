<?php
/**
 * Endpoint adapter — GET /backend/api/catalog.php[?year=N]
 *
 * Public academic catalog: full structure by default, or one year's
 * semesters/courses when a year parameter is supplied. Thin controller;
 * all logic lives in the Academic Catalog component.
 */
require_once dirname(__DIR__) . '/components/common/autoload.php';

RH_Http::cors();
RH_Http::preflight();
RH_Http::requireMethod('GET');

if (isset($_GET['year']) && $_GET['year'] !== '') {
    $year = filter_var($_GET['year'], FILTER_VALIDATE_INT);
    if ($year === false || $year < 1 || $year > 6) {
        RH_Http::error(400, 'Invalid year');
    }
    RH_Http::json(['year' => $year, 'semesters' => CatalogService::getCoursesByYear($year)], 200);
}

RH_Http::json(['departments' => CatalogService::getFullStructure()], 200);

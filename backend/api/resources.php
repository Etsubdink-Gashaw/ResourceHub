<?php
/**
 * Endpoint adapter — GET /backend/api/resources.php
 *
 * Public listing of approved resources.
 *   ?type=book|handout            (required)
 *   &year=2                       (optional)
 *   &course_id=17                 (optional, resolved via ICourseLookup)
 *   &course_name=Discrete Maths   (optional, resolved via ICourseLookup)
 *
 * Thin controller; all logic lives in the Resource Management component.
 */
require_once dirname(__DIR__) . '/components/common/autoload.php';

RH_Http::cors();
RH_Http::preflight();
RH_Http::requireMethod('GET');

$type = isset($_GET['type']) ? $_GET['type'] : '';

if (!ResourceService::validType($type)) {
    RH_Http::error(400, "type must be 'book' or 'handout'");
}

$year = null;
if (isset($_GET['year']) && $_GET['year'] !== '') {
    $year = filter_var($_GET['year'], FILTER_VALIDATE_INT);
    if ($year === false || $year < 1 || $year > 6) {
        RH_Http::error(400, 'Invalid year');
    }
}

$courseName = null;

// Resolve a catalog course id to its canonical name (ICourseLookup).
if (isset($_GET['course_id']) && $_GET['course_id'] !== '') {
    $courseId = filter_var($_GET['course_id'], FILTER_VALIDATE_INT);
    if ($courseId === false || $courseId <= 0) {
        RH_Http::error(400, 'Invalid course_id');
    }
    $details = CourseLookup::getCourseDetails($courseId);
    if ($details === null) {
        RH_Http::error(404, 'Course not found');
    }
    $courseName = $details['name'];
    if ($year === null) {
        $year = $details['year'];
    }
}

// Resolve a fuzzy course name against the catalog for that year.
if ($courseName === null && isset($_GET['course_name']) && $_GET['course_name'] !== '') {
    $probe = trim((string) $_GET['course_name']);
    if ($probe !== '') {
        if ($year !== null) {
            $hit = CourseLookup::findCourseByName($year, $probe);
            if ($hit !== null) {
                $courseName = $hit['name'];
            }
        }
        if ($courseName === null) {
            $courseName = $probe; // fall back to a direct table filter
        }
    }
}

$resources = ResourceService::listResources($type, $year, $courseName);

RH_Http::json([
    'type'      => $type,
    'year'      => $year,
    'course'    => $courseName,
    'count'     => count($resources),
    'resources' => $resources,
], 200);

<?php
/**
 * Academic Catalog — Academic Data (IAcademicData provider)
 *
 * Reporting consumes this interface for academic report breakdowns and
 * never queries departments/courses directly.
 */
class AcademicData {

    /**
     * IAcademicData: getAcademicStructure()
     *
     * Departments with years, semesters, and course counts, plus the
     * course ids/names Reporting needs to label resource statistics.
     *
     * @return array
     */
    public static function getAcademicStructure() {
        return CatalogService::getFullStructure();
    }
}

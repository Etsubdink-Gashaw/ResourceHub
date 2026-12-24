<?php
/**
 * Reporting — Report Service
 *
 * Owns no business tables. Every number comes from the responsible
 * component through its interface: IUserStatistics (Identity & Access),
 * IResourceStatistics (Resource Management), IApprovalStatistics
 * (Approval Workflow), IAcademicData (Academic Catalog).
 */
class ReportService {

    /** @return array One of the four report payloads. */
    public static function dataset($name) {
        switch ($name) {
            case 'users':
                return self::userReport();
            case 'resources':
                return self::resourceReport();
            case 'approvals':
                return self::approvalReport();
            case 'academic':
                return self::academicReport();
        }
        return null;
    }

    public static function validDataset($name) {
        return in_array($name, ['users', 'resources', 'approvals', 'academic'], true);
    }

    /** IUserStatistics. */
    public static function userReport() {
        return UserStatistics::getUserStatistics();
    }

    /** IResourceStatistics. */
    public static function resourceReport() {
        return ResourceStatistics::getResourceStatistics();
    }

    /** IApprovalStatistics. */
    public static function approvalReport() {
        return ApprovalStatistics::getApprovalStatistics();
    }

    /**
     * IAcademicData merged with approved resource counts obtained through
     * IResourceStatistics, so academic report rows carry resource volume
     * without Reporting querying resource tables itself.
     */
    public static function academicReport() {
        $structure = AcademicData::getAcademicStructure();
        $byCourse   = ResourceStatistics::getResourceStatistics()['approved_by_course'];

        foreach ($structure as $di => $department) {
            foreach ($structure[$di]['years'] as $yi => $yearBlock) {
                foreach ($structure[$di]['years'][$yi]['semesters'] as $si => $semesterBlock) {
                    foreach ($structure[$di]['years'][$yi]['semesters'][$si]['courses'] as $ci => $course) {
                        $name = $course['name'];
                        $structure[$di]['years'][$yi]['semesters'][$si]['courses'][$ci]['approved_resources'] =
                            isset($byCourse[$name]) ? $byCourse[$name] : 0;
                    }
                }
            }
        }

        return $structure;
    }

    /**
     * Build spreadsheet sheets for one dataset. Used by the export writers;
     * headers/rows are plain scalar arrays.
     *
     * @return array [{sheet_name, headers, rows}]
     */
    public static function sheets($name) {
        switch ($name) {
            case 'users':
                return self::userSheets(self::userReport());
            case 'resources':
                return self::resourceSheets(self::resourceReport());
            case 'approvals':
                return self::approvalSheets(self::approvalReport());
            case 'academic':
                return self::academicSheets(self::academicReport());
        }
        return [];
    }

    private static function userSheets($data) {
        $rows = [['total_users', $data['total_users']]];
        foreach ($data['by_role'] as $r)   { $rows[] = ['role: ' . $r['role'], (int) $r['count']]; }
        foreach ($data['by_status'] as $r) { $rows[] = ['status: ' . $r['status'], (int) $r['count']]; }
        foreach ($data['signups_by_month'] as $r) { $rows[] = ['signups ' . $r['month'], (int) $r['count']]; }
        return [['sheet_name' => 'Users', 'headers' => ['Metric', 'Value'], 'rows' => $rows]];
    }

    private static function resourceSheets($data) {
        $rows = [
            ['books total', $data['books']['total']],
            ['books approved', $data['books']['approved']],
            ['books pending', $data['books']['pending']],
            ['books rejected', $data['books']['rejected']],
            ['book downloads', $data['books']['downloads']],
            ['handouts total', $data['handouts']['total']],
            ['handouts approved', $data['handouts']['approved']],
            ['handouts pending', $data['handouts']['pending']],
            ['handouts rejected', $data['handouts']['rejected']],
            ['handout downloads', $data['handouts']['downloads']],
        ];
        foreach ($data['approved_by_year'] as $y) {
            $rows[] = ['approved year ' . $y['year'] . ' books', $y['books']];
            $rows[] = ['approved year ' . $y['year'] . ' handouts', $y['handouts']];
        }

        $top = [['sheet_name' => 'Top Downloads', 'headers' => ['Type', 'File', 'Course', 'Year', 'Downloads'], 'rows' => []]];
        foreach ($data['top_downloads'] as $t) {
            $top[0]['rows'][] = [$t['type'], $t['file_name'], $t['course_name'], (int) $t['year'], (int) $t['download_count']];
        }

        return array_merge(
            [['sheet_name' => 'Resources', 'headers' => ['Metric', 'Value'], 'rows' => $rows]],
            $top
        );
    }

    private static function approvalSheets($data) {
        $rows = [
            ['total submissions', $data['total_submissions']],
            ['pending', $data['by_status']['pending']],
            ['approved', $data['by_status']['approved']],
            ['rejected', $data['by_status']['rejected']],
            ['avg seconds to decision', $data['avg_seconds_to_decision']],
        ];
        $reviewer = [['sheet_name' => 'Reviewers', 'headers' => ['Reviewer', 'Decision', 'Count'], 'rows' => []]];
        foreach ($data['decisions_by_reviewer'] as $r) {
            $reviewer[0]['rows'][] = [$r['reviewer'], $r['decision'], (int) $r['count']];
        }
        return array_merge(
            [['sheet_name' => 'Approvals', 'headers' => ['Metric', 'Value'], 'rows' => $rows]],
            $reviewer
        );
    }

    private static function academicSheets($structure) {
        $rows = [];
        foreach ($structure as $department) {
            foreach ($department['years'] as $yearBlock) {
                foreach ($yearBlock['semesters'] as $semesterBlock) {
                    foreach ($semesterBlock['courses'] as $course) {
                        $rows[] = [
                            $department['department'],
                            $yearBlock['year'],
                            $semesterBlock['semester'],
                            $course['name'],
                            $course['approved_resources'],
                        ];
                    }
                }
            }
        }
        return [[
            'sheet_name' => 'Academic Structure',
            'headers'    => ['Department', 'Year', 'Semester', 'Course', 'Approved Resources'],
            'rows'       => $rows,
        ]];
    }
}

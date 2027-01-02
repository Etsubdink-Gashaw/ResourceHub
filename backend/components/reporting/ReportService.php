<?php


class ReportService {
    const DATASETS = ['users', 'resources', 'approvals', 'academic'];

    public static function validDataset($dataset) {
        return in_array((string)$dataset, self::DATASETS, true);
    }

    public static function dataset($dataset) {
        switch ((string)$dataset) {
            case 'users':
                return UserStatistics::getUserStatistics();
            case 'resources':
                return ResourceStatistics::getResourceStatistics();
            case 'approvals':
                return ApprovalStatistics::getApprovalStatistics();
            case 'academic':
                return AcademicData::getAcademicStructure();
        }
        return null;
    }

    /** Build the sheet list consumed by CsvWriter / ExcelWriter. */
    public static function sheets($dataset) {
        $data = self::dataset($dataset);
        $rows = [];
        self::flatten($data, '', $rows);
        return [[
            'headers' => ['Metric', 'Value'],
            'rows' => $rows,
        ]];
    }

   
    private static function flatten($value, $prefix, array &$rows) {
        if (!is_array($value)) {
            $rows[] = ['metric' => $prefix === '' ? 'value' : $prefix, 'value' => $value];
            return;
        }
        $indexed = array_keys($value) === range(0, count($value) - 1);
        if ($indexed && empty($value)) {
            $rows[] = ['metric' => $prefix === '' ? 'value' : $prefix, 'value' => ''];
            return;
        }
        foreach ($value as $key => $item) {
            $label = $prefix === '' ? (string)$key : $prefix . '.' . (is_int($key) ? ($key + 1) : $key);
            if (is_array($item) && self::isAssociative($item)) {
                self::flatten($item, $label, $rows);
            } elseif (is_array($item)) {
                self::flatten($item, $label, $rows);
            } else {
                $rows[] = ['metric' => $label, 'value' => $item];
            }
        }
    }

    private static function isAssociative(array $array) {
        return array_keys($array) !== range(0, count($array) - 1);
    }
}

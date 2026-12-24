<?php
/**
 * Reporting — Excel (.xlsx) export writer.
 *
 * Emits a minimal valid workbook with ZipArchive and inline-string
 * worksheet XML; no third-party spreadsheet library is required. Falls
 * back to CSV bytes when ZipArchive is unavailable.
 */
class ExcelWriter {

    /**
     * @param  array $datasets [{sheet_name, headers, rows}]
     * @return array ['content' => string, 'mime' => string, 'extension' => 'xlsx'|'csv']
     */
    public static function produce(array $datasets) {
        if (!class_exists('ZipArchive')) {
            return [
                'content'   => CsvWriter::produce($datasets),
                'mime'      => 'text/csv',
                'extension' => 'csv',
            ];
        }

        $sheets = [];
        $n = 0;
        foreach ($datasets as $dataset) {
            $n++;
            $sheets[] = [
                'name' => 'Sheet' . $n,
                'xml'  => self::sheetXml($dataset),
            ];
        }

        $contentTypes  = self::contentTypesXml(count($sheets));
        $workbook      = self::workbookXml($sheets);
        $workbookRels = self::workbookRelsXml(count($sheets));

        $zip = new ZipArchive();
        $temp = tempnam(sys_get_temp_dir(), 'rh_xlsx');
        $zip->open($temp, ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', self::rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/styles.xml', self::stylesXml());
        foreach ($sheets as $i => $sheet) {
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $sheet['xml']);
        }
        $zip->close();

        $content = file_get_contents($temp);
        @unlink($temp);

        return [
            'content'   => $content,
            'mime'      => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'extension' => 'xlsx',
        ];
    }

    private static function esc($value) {
        return htmlspecialchars((string) $value, ENT_XML1, 'UTF-8');
    }

    private static function colLetter($index) {
        $letter = '';
        while ($index > 0) {
            $rem = ($index - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $index = intdiv($index - $rem, 26);
        }
        return $letter === '' ? 'A' : $letter;
    }

    private static function cell($columnIndex, $rowIndex, $value) {
        $ref = self::colLetter($columnIndex) . $rowIndex;
        if (is_int($value) || is_float($value)) {
            return '<c r="' . $ref . '"><v>' . $value . '</v></c>';
        }
        return '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc($value) . '</t></is></c>';
    }

    private static function sheetXml($dataset) {
        $headers = isset($dataset['headers']) ? array_values($dataset['headers']) : [];
        $rows    = isset($dataset['rows']) ? $dataset['rows'] : [];

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
             . '<sheetData>';

        $rowIndex = 1;
        $xml .= '<row r="' . $rowIndex . '">';
        foreach ($headers as $c => $header) {
            $xml .= self::cell($c + 1, $rowIndex, $header);
        }
        $xml .= '</row>';

        foreach ($rows as $row) {
            $rowIndex++;
            $xml .= '<row r="' . $rowIndex . '">';
            foreach (array_values($row) as $c => $value) {
                $xml .= self::cell($c + 1, $rowIndex, $value);
            }
            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';
        return $xml;
    }

    private static function contentTypesXml($sheetCount) {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
             . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
             . '<Default Extension="xml" ContentType="application/xml"/>'
             . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
             . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $xml .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml"'
                   . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return $xml . '</Types>';
    }

    private static function rootRelsXml() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
             . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
             . '</Relationships>';
    }

    private static function workbookXml($sheets) {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
             . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
             . '<sheets>';
        foreach ($sheets as $i => $sheet) {
            $xml .= '<sheet name="' . self::esc($sheet['name']) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        }
        return $xml . '</sheets></workbook>';
    }

    private static function workbookRelsXml($sheetCount) {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
             . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $xml .= '<Relationship Id="rId' . ($i + 1) . '"'
                   . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
                   . ' Target="worksheets/sheet' . $i . '.xml"/>';
        }
        return $xml . '</Relationships>';
    }

    private static function stylesXml() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
             . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
             . '<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
             . '<borders count="1"><border/></borders>'
             . '<cellStyleXfs count="1"><xf/></cellStyleXfs>'
             . '<cellXfs count="1"><xf/></cellXfs>'
             . '</styleSheet>';
    }
}

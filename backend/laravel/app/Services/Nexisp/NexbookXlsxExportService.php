<?php

namespace App\Services\Nexisp;

use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Creates minimal Office Open XML workbooks without evaluating cell formulas.
 * Text is always emitted as inline strings; only explicitly typed numeric cells
 * become numeric spreadsheet cells.
 */
class NexbookXlsxExportService
{
    public function download(string $filename, string $sheetName, array $headers, iterable $rows): BinaryFileResponse
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The ZIP extension is required for Excel workbook exports.');
        }
        if ($headers === [] || count($headers) > 100) {
            throw new RuntimeException('A spreadsheet must contain between 1 and 100 columns.');
        }

        $sheetName = trim(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $sheetName) ?? 'Report');
        $sheetName = mb_substr($sheetName !== '' ? $sheetName : 'Report', 0, 31);
        $xmlRows = [];
        $rowNumber = 1;
        $xmlRows[] = $this->rowXml($headers, $rowNumber++, true);
        foreach ($rows as $row) {
            if ($rowNumber > 50001) {
                throw new RuntimeException('This export exceeds the 50,000 row limit. Narrow the report period.');
            }
            if (count($row) > count($headers)) {
                throw new RuntimeException('A spreadsheet row contains more cells than the header.');
            }
            $xmlRows[] = $this->rowXml($row, $rowNumber++);
        }

        $lastColumn = $this->columnName(count($headers));
        $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<dimension ref="A1:' . $lastColumn . ($rowNumber - 1) . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="18"/><sheetData>' . implode('', $xmlRows) . '</sheetData>'
            . '<autoFilter ref="A1:' . $lastColumn . ($rowNumber - 1) . '"/>'
            . '</worksheet>';

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="' . $this->xml($sheetName) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0"/></cellXfs>'
                . '</styleSheet>',
            'xl/worksheets/sheet1.xml' => $worksheet,
        ];

        $path = tempnam(sys_get_temp_dir(), 'nexbook-xlsx-');
        if ($path === false) {
            throw new RuntimeException('Unable to prepare the spreadsheet export.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            @unlink($path);
            throw new RuntimeException('Unable to create the Excel workbook.');
        }
        foreach ($files as $name => $contents) {
            if (!$zip->addFromString($name, $contents)) {
                $zip->close();
                @unlink($path);
                throw new RuntimeException('Unable to write the Excel workbook.');
            }
        }
        if (!$zip->close()) {
            @unlink($path);
            throw new RuntimeException('Unable to finish the Excel workbook.');
        }

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }

    private function rowXml(array $cells, int $rowNumber, bool $header = false): string
    {
        $xml = '<row r="' . $rowNumber . '">';
        foreach (array_values($cells) as $index => $cell) {
            $reference = $this->columnName($index + 1) . $rowNumber;
            $value = is_array($cell) && array_key_exists('value', $cell) ? $cell['value'] : $cell;
            $type = is_array($cell) ? ($cell['type'] ?? 'text') : 'text';
            if ($type === 'number' && preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/', (string) $value)) {
                $xml .= '<c r="' . $reference . '" t="n"><v>' . $this->xml((string) $value) . '</v></c>';
            } else {
                $xml .= '<c r="' . $reference . '" t="inlineStr"' . ($header ? ' s="1"' : '') . '><is><t xml:space="preserve">'
                    . $this->xml((string) $value) . '</t></is></c>';
            }
        }
        return $xml . '</row>';
    }

    private function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)) . $name;
            $number = intdiv($number, 26);
        }
        return $name;
    }

    private function xml(string $value): string
    {
        $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        $value = preg_replace('/[^\\x{9}\\x{A}\\x{D}\\x{20}-\\x{D7FF}\\x{E000}-\\x{FFFD}\\x{10000}-\\x{10FFFF}]/u', '', $value) ?? '';
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

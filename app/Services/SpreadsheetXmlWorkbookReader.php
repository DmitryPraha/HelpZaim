<?php

namespace App\Services;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class SpreadsheetXmlWorkbookReader
{
    /**
     * @return list<array{number:int,cells:array<string,string>}>
     */
    public function readSheet(string $path, string $sheetName): array
    {
        $zip = new ZipArchive();
        $opened = $zip->open($path);

        if ($opened !== true) {
            throw new RuntimeException('Unable to open workbook: '.$path);
        }

        try {
            $sharedStrings = $this->parseSharedStrings((string) $zip->getFromName('xl/sharedStrings.xml'));
            $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
            $workbookRelsXml = (string) $zip->getFromName('xl/_rels/workbook.xml.rels');

            $sheetPath = $this->resolveSheetPath($sheetName, $workbookXml, $workbookRelsXml);

            return $this->parseSheetRows((string) $zip->getFromName($sheetPath), $sharedStrings);
        } finally {
            $zip->close();
        }
    }

    /**
     * @return list<string>
     */
    private function parseSharedStrings(string $xml): array
    {
        if ($xml === '') {
            return [];
        }

        $document = simplexml_load_string($xml);

        if (! $document instanceof SimpleXMLElement) {
            return [];
        }

        $document->registerXPathNamespace('main', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $strings = [];

        /** @var array<int, SimpleXMLElement> $items */
        $items = $document->xpath('//main:si') ?: [];

        foreach ($items as $item) {
            $strings[] = $this->extractSpreadsheetText($item);
        }

        return $strings;
    }

    private function resolveSheetPath(string $sheetName, string $workbookXml, string $relsXml): string
    {
        $workbook = simplexml_load_string($workbookXml);
        $relationships = simplexml_load_string($relsXml);

        if (! $workbook instanceof SimpleXMLElement || ! $relationships instanceof SimpleXMLElement) {
            throw new RuntimeException('Unable to parse workbook metadata.');
        }

        $workbook->registerXPathNamespace('main', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $workbook->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $relationships->registerXPathNamespace('rel', 'http://schemas.openxmlformats.org/package/2006/relationships');

        $relationshipTargets = [];

        /** @var array<int, SimpleXMLElement> $relationshipNodes */
        $relationshipNodes = $relationships->xpath('//rel:Relationship') ?: [];

        foreach ($relationshipNodes as $relationship) {
            $id = (string) ($relationship['Id'] ?? '');
            $target = (string) ($relationship['Target'] ?? '');

            if ($id !== '' && $target !== '') {
                $relationshipTargets[$id] = $target;
            }
        }

        /** @var array<int, SimpleXMLElement> $sheetNodes */
        $sheetNodes = $workbook->xpath('//main:sheets/main:sheet') ?: [];

        foreach ($sheetNodes as $sheet) {
            if ((string) ($sheet['name'] ?? '') !== $sheetName) {
                continue;
            }

            $relationshipId = (string) ($sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '');
            $target = $relationshipTargets[$relationshipId] ?? null;

            if ($target === null) {
                break;
            }

            return $this->normalizeSheetPath($target);
        }

        throw new RuntimeException('Unable to find worksheet "'.$sheetName.'" in workbook.');
    }

    private function normalizeSheetPath(string $target): string
    {
        $target = ltrim($target, '/');

        if (str_starts_with($target, 'xl/')) {
            return $target;
        }

        return 'xl/'.ltrim($target, '/');
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return list<array{number:int,cells:array<string,string>}>
     */
    private function parseSheetRows(string $sheetXml, array $sharedStrings): array
    {
        if ($sheetXml === '') {
            return [];
        }

        $document = simplexml_load_string($sheetXml);

        if (! $document instanceof SimpleXMLElement) {
            return [];
        }

        $document->registerXPathNamespace('main', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        /** @var array<int, SimpleXMLElement> $rows */
        $rows = $document->xpath('//main:sheetData/main:row') ?: [];

        $result = [];

        foreach ($rows as $row) {
            $cells = [];

            foreach ($row->c as $cell) {
                $reference = (string) ($cell['r'] ?? '');
                $column = preg_replace('/\d+/u', '', $reference) ?? '';

                if ($column === '') {
                    continue;
                }

                $cells[$column] = $this->extractCellValue($cell, $sharedStrings);
            }

            $result[] = [
                'number' => (int) ($row['r'] ?? 0),
                'cells' => $cells,
            ];
        }

        return $result;
    }

    /**
     * @param  list<string>  $sharedStrings
     */
    private function extractCellValue(SimpleXMLElement $cell, array $sharedStrings): string
    {
        $type = (string) ($cell['t'] ?? '');

        if ($type === 's') {
            $index = (int) ($cell->v ?? -1);

            return trim((string) ($sharedStrings[$index] ?? ''));
        }

        if ($type === 'inlineStr') {
            return $this->extractSpreadsheetText($cell);
        }

        $value = trim((string) ($cell->v ?? ''));

        if (preg_match('/^-?\d+\.0$/', $value) === 1) {
            return (string) (int) round((float) $value);
        }

        return $value;
    }

    private function extractSpreadsheetText(SimpleXMLElement $node): string
    {
        $parts = [];

        foreach ($node->xpath('.//*[local-name()="t"]') ?: [] as $textNode) {
            $parts[] = (string) $textNode;
        }

        return trim(implode('', $parts));
    }
}

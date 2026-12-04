<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Minimal reader for the first worksheet of an .xlsx file. Returns raw cell
 * values as strings, so numbers come back as Excel stores them (dates as
 * serial numbers, long numbers possibly in E notation).
 */
class XlsxReader
{
    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @return array<int, array<int, string>>
     */
    public function rows(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Unable to open spreadsheet {$path}");
        }

        try {
            $sharedStrings = $this->sharedStrings($zip);
            $sheet = $this->xml($zip, $this->firstSheetPath($zip));
            $rows = [];

            foreach ($sheet->children(self::MAIN_NS)->sheetData->row as $row) {
                $cells = [];
                foreach ($row->children(self::MAIN_NS)->c as $cell) {
                    $cells[$this->columnIndex((string) $cell->attributes()['r'])] = $this->cellValue($cell, $sharedStrings);
                }

                if ($cells === []) {
                    $rows[] = [];
                    continue;
                }

                $width = max(array_keys($cells)) + 1;
                $rows[] = array_map(fn ($index) => $cells[$index] ?? '', range(0, $width - 1));
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private function sharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $strings = [];
        foreach ($this->xml($zip, 'xl/sharedStrings.xml')->children(self::MAIN_NS)->si as $item) {
            $strings[] = $this->text($item);
        }

        return $strings;
    }

    private function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = $this->xml($zip, 'xl/workbook.xml');
        $sheet = $workbook->children(self::MAIN_NS)->sheets->sheet[0] ?? null;
        if ($sheet === null) {
            throw new RuntimeException('The spreadsheet has no worksheets.');
        }

        $relationshipId = (string) $sheet->attributes(self::REL_NS)['id'];
        $relationships = $this->xml($zip, 'xl/_rels/workbook.xml.rels');

        foreach ($relationships->children() as $relationship) {
            $attributes = $relationship->attributes();
            if ((string) $attributes['Id'] === $relationshipId) {
                $target = ltrim((string) $attributes['Target'], '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
            }
        }

        throw new RuntimeException('Unable to locate the first worksheet.');
    }

    private function cellValue(SimpleXMLElement $cell, array $sharedStrings): string
    {
        $children = $cell->children(self::MAIN_NS);

        return match ((string) $cell->attributes()['t']) {
            's' => $sharedStrings[(int) $children->v] ?? '',
            'inlineStr' => $this->text($children->is),
            default => (string) $children->v,
        };
    }

    private function text(SimpleXMLElement $element): string
    {
        $element->registerXPathNamespace('m', self::MAIN_NS);

        return implode('', array_map('strval', $element->xpath('.//m:t') ?: []));
    }

    private function columnIndex(string $reference): int
    {
        preg_match('/^[A-Z]+/', $reference, $matches);
        $index = 0;
        foreach (str_split($matches[0] ?? 'A') as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function xml(ZipArchive $zip, string $name): SimpleXMLElement
    {
        $contents = $zip->getFromName($name);
        if ($contents === false) {
            throw new RuntimeException("The spreadsheet is missing {$name}.");
        }

        return new SimpleXMLElement($contents, LIBXML_NONET);
    }
}

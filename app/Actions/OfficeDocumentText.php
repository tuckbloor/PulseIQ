<?php

namespace App\Actions;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class OfficeDocumentText
{
    public function extract(string $path, string $extension): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Office document indexing requires the PHP ZIP extension.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The Office file could not be opened.');
        }

        try {
            return $extension === 'xlsx' ? $this->workbook($zip) : $this->slides($zip);
        } finally {
            $zip->close();
        }
    }

    private function workbook(ZipArchive $zip): string
    {
        $workbook = $this->xml($zip, 'xl/workbook.xml');
        $relationships = $this->xml($zip, 'xl/_rels/workbook.xml.rels');
        $targets = [];
        foreach ($this->nodes($relationships, '/*/*[local-name()="Relationship"]') as $relation) {
            $target = preg_replace('~^/?xl/~', '', (string) $relation['Target']);
            if ((string) $relation['TargetMode'] !== 'External' && preg_match('~\Aworksheets/[a-zA-Z0-9_.-]+\.xml\z~', $target ?? '')) {
                $targets[(string) $relation['Id']] = 'xl/'.$target;
            }
        }

        $strings = [];
        if ($zip->locateName('xl/sharedStrings.xml') !== false) {
            foreach ($this->nodes($this->xml($zip, 'xl/sharedStrings.xml'), '/*/*[local-name()="si"]') as $item) {
                $strings[] = implode('', array_map(strval(...), $this->nodes($item, './/*[local-name()="t"]')));
            }
        }

        $sections = [];
        $size = 0;
        foreach ($this->nodes($workbook, '//*[local-name()="sheets"]/*[local-name()="sheet"]') as $sheet) {
            $relation = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $entry = $targets[(string) ($relation['id'] ?? '')] ?? null;
            if ($entry === null) {
                continue;
            }

            $lines = [];
            foreach ($this->nodes($this->xml($zip, $entry), '//*[local-name()="sheetData"]/*[local-name()="row"]') as $row) {
                $cells = [];
                foreach ($this->nodes($row, './*[local-name()="c"]') as $cell) {
                    $raw = (string) ($this->nodes($cell, './*[local-name()="v"]')[0] ?? '');
                    $value = match ((string) $cell['t']) {
                        's' => ctype_digit($raw) ? ($strings[(int) $raw] ?? '') : '',
                        'inlineStr' => implode('', array_map(strval(...), $this->nodes($cell, './/*[local-name()="t"]'))),
                        'b' => $raw === '' ? '' : ($raw === '1' ? 'TRUE' : 'FALSE'),
                        default => $raw,
                    };
                    if (trim($value) !== '') {
                        $cells[] = (string) $cell['r'].': '.trim($value);
                    }
                }
                if ($cells !== []) {
                    $line = implode(' | ', $cells);
                    $this->checkSize($size, $line);
                    $lines[] = $line;
                }
            }
            if ($lines !== []) {
                $sections[] = 'Worksheet: '.(string) $sheet['name']."\n".implode("\n", $lines);
            }
        }

        return implode("\n\n", $sections);
    }

    private function slides(ZipArchive $zip): string
    {
        $entries = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->getNameIndex($index);
            if (is_string($entry) && preg_match('~\Appt/slides/slide(\d+)\.xml\z~', $entry, $match)) {
                $entries[(int) $match[1]] = $entry;
            }
        }

        ksort($entries);
        $sections = [];
        $size = 0;
        foreach ($entries as $number => $entry) {
            $lines = [];
            foreach ($this->nodes($this->xml($zip, $entry), '//*[local-name()="p"]') as $paragraph) {
                $line = trim(implode('', array_map(strval(...), $this->nodes($paragraph, './/*[local-name()="t"]'))));
                if ($line !== '') {
                    $this->checkSize($size, $line);
                    $lines[] = $line;
                }
            }
            if ($lines !== []) {
                $sections[] = "Slide {$number}\n".implode("\n", $lines);
            }
        }

        return implode("\n\n", $sections);
    }

    private function checkSize(int &$size, string $line): void
    {
        $size += strlen($line) + 1;
        if ($size > 1_200_000) {
            throw new RuntimeException('The extracted Office text exceeds the indexing limit.');
        }
    }

    /** @return list<SimpleXMLElement> */
    private function nodes(SimpleXMLElement $xml, string $xpath): array
    {
        return array_values($xml->xpath($xpath) ?: []);
    }

    private function xml(ZipArchive $zip, string $entry): SimpleXMLElement
    {
        $metadata = $zip->statName($entry);
        if ($metadata === false || $metadata['size'] > 8_000_000) {
            throw new RuntimeException('An Office file section is missing or exceeds the indexing limit.');
        }

        $content = $zip->getFromName($entry);
        $xml = is_string($content) && ! str_contains($content, '<!DOCTYPE')
            ? simplexml_load_string($content, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            : false;
        if ($xml === false) {
            throw new RuntimeException('An Office file section contains invalid XML.');
        }

        return $xml;
    }
}

<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Minimal .xlsx reader (no external dependency).
 *
 * The CPD master lists are plain workbooks, so reading sharedStrings plus one
 * worksheet is enough — and it keeps the app installable with a bare
 * `composer install`. Registration exports carry several sheets ("Worksheet",
 * "cpd", …), so the sheet can be chosen by name.
 */
class XlsxReader
{
    /** @var array<int, string> */
    private array $shared = [];

    /**
     * @param  string|null  $sheet  worksheet name; first sheet when null
     * @return array<int, array<int, string>> rows of cell values, 0-indexed
     */
    public function rows(string $path, ?string $sheet = null): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open workbook: {$path}");
        }

        $this->shared = $this->readSharedStrings($zip);
        $sheetXml = $zip->getFromName($this->sheetPath($zip, $sheet));
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException(
                $sheet ? "Worksheet \"{$sheet}\" not found." : 'Workbook has no readable worksheet.'
            );
        }

        return $this->parseSheet($sheetXml);
    }

    /**
     * Worksheet names in workbook order.
     *
     * @return array<int, string>
     */
    public function sheetNames(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open workbook: {$path}");
        }

        $wb = $zip->getFromName('xl/workbook.xml');
        $zip->close();

        if ($wb === false) {
            return [];
        }

        preg_match_all('#<sheet\b[^>]*>#', $wb, $m);

        $names = [];
        foreach ($m[0] as $tag) {
            if (preg_match('#name="([^"]*)"#', $tag, $n)) {
                $names[] = html_entity_decode($n[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
        }

        return $names;
    }

    /**
     * @return array<int, string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $out = [];
        if (preg_match_all('#<si\b[^>]*>(.*?)</si>#s', $xml, $m)) {
            foreach ($m[1] as $si) {
                // A string item may be split into runs (<r><t>..</t></r>).
                preg_match_all('#<t\b[^>]*>(.*?)</t>#s', $si, $t);
                $out[] = html_entity_decode(implode('', $t[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
        }

        return $out;
    }

    private function sheetPath(ZipArchive $zip, ?string $sheet): string
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($wb !== false && $rels !== false) {
            preg_match_all('#<sheet\b[^>]*>#', $wb, $m);

            $rid = null;
            foreach ($m[0] as $tag) {
                $name = preg_match('#name="([^"]*)"#', $tag, $n)
                    ? html_entity_decode($n[1], ENT_QUOTES | ENT_XML1, 'UTF-8')
                    : null;

                if ($sheet === null || $name === $sheet) {
                    if (preg_match('#r:id="(rId\d+)"#', $tag, $r)) {
                        $rid = $r[1];
                        break;
                    }
                }
            }

            if ($rid !== null && preg_match_all('#<Relationship\b[^>]*>#', $rels, $rm)) {
                foreach ($rm[0] as $tag) {
                    if (! preg_match('#Id="' . $rid . '"#', $tag)) {
                        continue;
                    }
                    if (! preg_match('#Target="([^"]+)"#', $tag, $t)) {
                        continue;
                    }
                    // Targets are either "worksheets/sheet2.xml" or
                    // "/xl/worksheets/sheet2.xml" depending on the writer.
                    $target = ltrim($t[1], '/');

                    return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseSheet(string $xml): array
    {
        $rows = [];

        if (! preg_match_all('#<row\b[^>]*>(.*?)</row>#s', $xml, $rowMatches)) {
            return $rows;
        }

        foreach ($rowMatches[1] as $rowXml) {
            $cells = [];

            if (preg_match_all('#<c\b([^>]*)>(.*?)</c>#s', $rowXml, $cellMatches, PREG_SET_ORDER)) {
                foreach ($cellMatches as $cell) {
                    $attrs = $cell[1];
                    $body  = $cell[2];

                    preg_match('#r="([A-Z]+)(\d+)"#', $attrs, $ref);
                    $col = $ref ? $this->columnIndex($ref[1]) : count($cells);

                    $type = preg_match('#t="([^"]+)"#', $attrs, $tm) ? $tm[1] : 'n';
                    $value = '';

                    if (preg_match('#<v>(.*?)</v>#s', $body, $vm)) {
                        $raw = $vm[1];
                        $value = $type === 's'
                            ? ($this->shared[(int) $raw] ?? '')
                            : html_entity_decode($raw, ENT_QUOTES | ENT_XML1, 'UTF-8');
                    } elseif (preg_match('#<is>(.*?)</is>#s', $body, $im)) {
                        preg_match_all('#<t\b[^>]*>(.*?)</t>#s', $im[1], $tm2);
                        $value = html_entity_decode(implode('', $tm2[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
                    }

                    $cells[$col] = trim($value);
                }
            }

            if ($cells === []) {
                continue;
            }

            $width = max(array_keys($cells)) + 1;
            $line = array_fill(0, $width, '');
            foreach ($cells as $i => $v) {
                $line[$i] = $v;
            }

            $rows[] = $line;
        }

        return $rows;
    }

    private function columnIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split($letters) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }
}

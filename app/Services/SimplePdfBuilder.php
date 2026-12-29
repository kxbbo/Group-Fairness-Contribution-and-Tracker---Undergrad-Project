<?php

namespace App\Services;

/**
 * Lightweight zero-dependency PDF 1.4 generator for F20 report downloads.
 * Generates valid binary PDF documents usable in both full Laravel 12 and XAMPP standalone mode.
 */
class SimplePdfBuilder
{
    /**
     * Render text lines across one or more Letter pages using Courier monospace alignment.
     *
     * @param array<int, string> $lines
     */
    public static function buildFromLines(string $title, array $lines): string
    {
        $maxLinesPerPage = 48;
        $cleanLines = [];
        foreach ($lines as $line) {
            $sanitized = self::sanitizeAscii((string) $line);
            foreach (self::wrapLine($sanitized, 94) as $part) {
                $cleanLines[] = $part;
            }
        }
        if (empty($cleanLines)) {
            $cleanLines[] = 'No report data available.';
        }

        $pagesLines = array_chunk($cleanLines, $maxLinesPerPage);

        $objects = [];
        // 1: Catalog, 2: Pages placeholder, 3: Courier font, 4: Helvetica-Bold font
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = '';
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";

        $pageObjIds = [];
        $nextId = 5;
        $safeTitle = self::escapePdfText(self::sanitizeAscii($title));

        foreach ($pagesLines as $pageIdx => $pageLines) {
            $pageNum = $pageIdx + 1;
            $stream = "BT\n/F2 13 Tf\n40 752 Td\n({$safeTitle}) Tj\n";
            $stream .= "/F1 9 Tf\n0 -18 Td\n(Page {$pageNum} of " . count($pagesLines) . ") Tj\n0 -16 Td\n";

            foreach ($pageLines as $rowLine) {
                $escaped = self::escapePdfText($rowLine);
                $stream .= "({$escaped}) Tj\n0 -14 Td\n";
            }
            $stream .= "ET\n";

            $contentObjId = $nextId++;
            $pageObjId = $nextId++;
            $objects[$contentObjId] = "<< /Length " . strlen($stream) . " >>\nstream\n{$stream}endstream";
            $objects[$pageObjId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] "
                . "/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentObjId} 0 R >>";
            $pageObjIds[] = $pageObjId;
        }

        $kidsStr = implode(' ', array_map(fn (int $id): string => "{$id} 0 R", $pageObjIds));
        $objects[2] = "<< /Type /Pages /Kids [ {$kidsStr} ] /Count " . count($pageObjIds) . " >>";

        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $totalObjs = count($objects) + 1;
        $pdf .= "xref\n0 {$totalObjs}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$totalObjs} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    private static function sanitizeAscii(string $text): string
    {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? '';
        }
        return preg_replace('/[\r\n\t]+/', ' ', (string) $converted) ?? '';
    }

    /**
     * @return array<int, string>
     */
    private static function wrapLine(string $text, int $width): array
    {
        if (strlen($text) <= $width) {
            return [$text];
        }
        return explode("\n", wordwrap($text, $width, "\n", true));
    }

    private static function escapePdfText(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}

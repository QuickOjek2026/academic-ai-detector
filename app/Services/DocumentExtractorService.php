<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Smalot\PdfParser\Parser;

class DocumentExtractorService
{
    /**
     * Parse page exclusion expression such as:
     * - "1,5,6" => [1, 5, 6]
     * - "1,4-7,10" => [1, 4, 5, 6, 7, 10]
     */
    public function parseExcludedPages(?string $spec): array
    {
        $spec = trim((string) $spec);
        if ($spec === '') {
            return [];
        }

        $pages = [];
        $parts = preg_split('/\s*,\s*/', $spec) ?: [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $part, $m)) {
                $start = (int) $m[1];
                $end = (int) $m[2];
                if ($start > $end) {
                    [$start, $end] = [$end, $start];
                }
                $end = min($end, $start + 500); // safety cap
                for ($p = max(1, $start); $p <= $end; $p++) {
                    $pages[$p] = true;
                }
            } elseif (preg_match('/^\d+$/', $part)) {
                $p = (int) $part;
                if ($p >= 1) {
                    $pages[$p] = true;
                }
            }
        }

        $list = array_keys($pages);
        sort($list);
        return $list;
    }

    /**
     * Format sorted page numbers into compact ranges, e.g. [1..15, 21..30] => "1-15, 21-30".
     */
    public function formatPageRanges(array $pages): string
    {
        if (empty($pages)) {
            return '';
        }
        $pages = array_values(array_unique(array_map('intval', $pages)));
        sort($pages);

        $ranges = [];
        $start = $pages[0];
        $prev = $pages[0];

        for ($i = 1, $n = count($pages); $i < $n; $i++) {
            if ($pages[$i] === $prev + 1) {
                $prev = $pages[$i];
            } else {
                $ranges[] = ($start === $prev) ? (string) $start : "{$start}-{$prev}";
                $start = $pages[$i];
                $prev = $pages[$i];
            }
        }
        $ranges[] = ($start === $prev) ? (string) $start : "{$start}-{$prev}";

        return implode(', ', $ranges);
    }

    /**
     * Extract text from PDF, DOCX, TXT, MD while optionally excluding specific PDF page numbers.
     *
     * @return array{text: string, total_pages: int, excluded_pages: int[], included_pages: int[], excluded_ranges: string, included_ranges: string}
     */
    public function extractWithMeta(UploadedFile $file, array $excludedPages = []): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        if ($ext === 'pdf') {
            $parser = new Parser();
            $pdf = $parser->parseFile($path);
            $pages = $pdf->getPages();
            $totalPages = count($pages);

            $excludedMap = array_flip($excludedPages);
            $includedPages = [];
            $actualExcluded = [];
            $collectedText = [];

            foreach ($pages as $idx => $page) {
                $pageNum = $idx + 1;
                if (isset($excludedMap[$pageNum])) {
                    $actualExcluded[] = $pageNum;
                    continue;
                }
                $includedPages[] = $pageNum;
                $pageText = trim($page->getText());
                if ($pageText !== '') {
                    $collectedText[] = $pageText;
                }
            }

            return [
                'text' => $this->normalizeText(implode("\n\n", $collectedText)),
                'total_pages' => $totalPages,
                'excluded_pages' => $actualExcluded,
                'included_pages' => $includedPages,
                'excluded_ranges' => $this->formatPageRanges($actualExcluded),
                'included_ranges' => $this->formatPageRanges($includedPages),
            ];
        }

        if ($ext === 'docx') {
            return [
                'text' => $this->normalizeText($this->extractDocx($path)),
                'total_pages' => 0,
                'excluded_pages' => [],
                'included_pages' => [],
                'excluded_ranges' => '',
                'included_ranges' => '',
            ];
        }

        return [
            'text' => $this->normalizeText(file_get_contents($path) ?: ''),
            'total_pages' => 0,
            'excluded_pages' => [],
            'included_pages' => [],
            'excluded_ranges' => '',
            'included_ranges' => '',
        ];
    }

    public function extract(UploadedFile $file): string
    {
        return $this->extractWithMeta($file)['text'];
    }

    private function extractDocx(string $filePath): string
    {
        $xml = '';

        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($filePath) === true) {
                $xml = $zip->getFromName('word/document.xml') ?: '';
                $zip->close();
            }
        } else {
            $escaped = str_replace("'", "''", $filePath);
            $ps = "Add-Type -AssemblyName System.IO.Compression.FileSystem; "
                . "\$z = [System.IO.Compression.ZipFile]::OpenRead('{$escaped}'); "
                . "try { \$e = \$z.GetEntry('word/document.xml'); "
                . "if (\$e) { \$r = New-Object System.IO.StreamReader(\$e.Open(), [System.Text.Encoding]::UTF8); "
                . "[Console]::OutputEncoding = [System.Text.Encoding]::UTF8; Write-Output \$r.ReadToEnd(); \$r.Close(); } "
                . "} finally { \$z.Dispose(); }";
            $cmd = 'powershell.exe -NoProfile -Command ' . escapeshellarg($ps);
            $xml = shell_exec($cmd) ?: '';
        }

        if ($xml === '') {
            return '';
        }

        $text = str_replace('</w:p>', "\n\n", $xml);
        $text = preg_replace('/<w:br[^>]*\/>/i', "\n", $text);
        $text = preg_replace('/<w:tab\/>/i', ' ', $text);
        $text = strip_tags($text);
        return html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);
        return trim($text);
    }
}

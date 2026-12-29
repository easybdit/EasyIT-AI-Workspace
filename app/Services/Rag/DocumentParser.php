<?php

namespace App\Services\Rag;

use RuntimeException;
use Smalot\PdfParser\Parser as PdfParser;
use ZipArchive;

/**
 * Pulls plain text out of an uploaded file, in pure PHP so it works the same
 * on Windows, Linux and Mac. Returns a list of pages: [['page' => 1, 'text' => '...'], ...].
 */
class DocumentParser
{
    public const EXTENSIONS = ['pdf', 'docx', 'xlsx', 'pptx', 'txt', 'md', 'csv', 'json', 'html', 'htm'];

    public function parse(string $path, string $extension): array
    {
        $extension = strtolower($extension);

        return match ($extension) {
            'pdf' => $this->pdf($path),
            'docx' => [['page' => null, 'text' => $this->officeXml($path, ['word/document.xml'], 'w:p')]],
            'pptx' => $this->pptx($path),
            'xlsx' => [['page' => null, 'text' => $this->xlsx($path)]],
            'html', 'htm' => [['page' => null, 'text' => $this->clean(html_entity_decode(strip_tags(preg_replace('#<(script|style)[^>]*>.*?</\1>#si', '', file_get_contents($path)))))]],
            'txt', 'md', 'csv', 'json' => [['page' => null, 'text' => $this->clean(file_get_contents($path))]],
            default => throw new RuntimeException("Files of type .{$extension} are not supported."),
        };
    }

    protected function pdf(string $path): array
    {
        $pdf = (new PdfParser)->parseFile($path);
        $pages = [];
        foreach ($pdf->getPages() as $i => $page) {
            $text = $this->clean($page->getText());
            if ($text !== '') {
                $pages[] = ['page' => $i + 1, 'text' => $text];
            }
        }

        return $pages;
    }

    protected function pptx(string $path): array
    {
        $zip = $this->open($path);
        $slides = [];
        for ($i = 1; ($xml = $zip->getFromName("ppt/slides/slide{$i}.xml")) !== false; $i++) {
            preg_match_all('#<a:t>(.*?)</a:t>#s', $xml, $m);
            $text = $this->clean(html_entity_decode(implode(' ', $m[1])));
            if ($text !== '') {
                $slides[] = ['page' => $i, 'text' => $text];
            }
        }
        $zip->close();

        return $slides;
    }

    protected function xlsx(string $path): string
    {
        $zip = $this->open($path);
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            preg_match_all('#<si>(.*?)</si>#s', $xml, $items);
            foreach ($items[1] as $item) {
                preg_match_all('#<t[^>]*>(.*?)</t>#s', $item, $t);
                $shared[] = html_entity_decode(implode('', $t[1]));
            }
        }
        $lines = [];
        for ($i = 1; ($sheet = $zip->getFromName("xl/worksheets/sheet{$i}.xml")) !== false; $i++) {
            preg_match_all('#<row[^>]*>(.*?)</row>#s', $sheet, $rows);
            foreach ($rows[1] as $row) {
                preg_match_all('#<c([^>]*)>(?:.*?<v>(.*?)</v>)?.*?</c>|<c([^>]*)/>#s', $row, $cells, PREG_SET_ORDER);
                $values = [];
                foreach ($cells as $cell) {
                    $attrs = $cell[1] ?? '';
                    $value = $cell[2] ?? '';
                    if (str_contains($attrs, 't="s"') && $value !== '') {
                        $value = $shared[(int) $value] ?? '';
                    } elseif (str_contains($attrs, 't="inlineStr"') && preg_match('#<t[^>]*>(.*?)</t>#s', $cell[0], $t)) {
                        $value = html_entity_decode($t[1]);
                    }
                    $values[] = $value;
                }
                $line = trim(implode(' | ', $values), ' |');
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
        }
        $zip->close();

        return implode("\n", $lines);
    }

    protected function officeXml(string $path, array $entries, string $paragraphTag): string
    {
        $zip = $this->open($path);
        $out = [];
        foreach ($entries as $entry) {
            $xml = $zip->getFromName($entry);
            if ($xml === false) {
                continue;
            }
            $xml = preg_replace('#</' . $paragraphTag . '>#', "\n", $xml);
            $xml = preg_replace('#<w:tab/>#', ' ', $xml);
            $out[] = html_entity_decode(strip_tags($xml));
        }
        $zip->close();

        return $this->clean(implode("\n", $out));
    }

    protected function open(string $path): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The file could not be opened. It may be damaged.');
        }

        return $zip;
    }

    protected function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace("/[ \t]+/u", ' ', $text);
        $text = preg_replace("/\n{3,}/u", "\n\n", $text);

        return trim($text);
    }
}

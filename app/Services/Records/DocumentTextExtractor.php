<?php

namespace App\Services\Records;

use DOMDocument;
use DOMXPath;
use RuntimeException;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/**
 * Pulls plain text out of a stored document.
 *
 * One entry point for every format the allowlist admits, because the reading job
 * has to decide what to do with a file long before it knows what the file is. The
 * formats split three ways:
 *
 *   - PDFs with embedded text are parsed first. Scanned PDFs fall back to
 *     Tesseract after their pages are rasterized by Poppler; supported images go
 *     directly to Tesseract.
 *   - Plain text and CSV are already text.
 *   - Office archives are ZIP containers, so their bytes are never the document's
 *     text and this deliberately refuses them rather than returning the archive's
 *     internal strings, which would be noise dressed up as content.
 *
 * Nothing here throws for an unreadable file. A corrupt PDF, a missing file or a
 * parser fault all become a null with a reason, because AGENTS.md requires that a
 * failed read never costs us the stored file and never blocks filing.
 */
class DocumentTextExtractor
{
    /** Bytes read from a text file. Above this it is a mislabelled binary. */
    private const MAX_TEXT_BYTES = 20971520;

    public function __construct(
        private readonly Parser $parser,
        private readonly TesseractOcr $ocr,
    ) {}

    /**
     * @return array{text: string, reason: string|null} The text, or the reason
     *                                                  there is none.
     */
    public function extract(string $absolutePath, string $mimeType, string $extension): array
    {
        $extension = strtolower(trim($extension));

        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return $this->none('The stored file could not be read.');
        }

        return match (true) {
            $this->isText($mimeType, $extension) => $this->fromTextFile($absolutePath),
            $extension === 'pdf' => $this->fromPdfOrOcr($absolutePath, $mimeType, $extension),
            $extension === 'docx' => $this->fromDocx($absolutePath),
            $extension === 'xlsx' => $this->fromXlsx($absolutePath),
            $this->isImage($mimeType, $extension) => $this->fromOcr($absolutePath, $mimeType, $extension),
            default => $this->none('This format carries no readable text layer.'),
        };
    }

    /**
     * @return array{text: string, reason: string|null}
     */
    private function fromPdf(string $absolutePath): array
    {
        try {
            $text = trim($this->parser->parseFile($absolutePath)->getText());
        } catch (Throwable $e) {
            // A corrupt or truncated PDF lands here. It is a Needs Review case, not
            // a job failure: the bytes are still stored and still fileable.
            return $this->none('The PDF could not be parsed: '.$e->getMessage());
        }

        if ($text === '') {
            return $this->none('The PDF has no text layer. It is probably a scan.');
        }

        return ['text' => $text, 'reason' => null];
    }

    /**
     * Preserve embedded PDF text extraction and OCR only scanned PDFs.
     *
     * @return array{text: string, reason: string|null}
     */
    private function fromPdfOrOcr(string $absolutePath, string $mimeType, string $extension): array
    {
        $text = $this->fromPdf($absolutePath);

        if ($text['reason'] === null || ! str_contains($text['reason'], 'no text layer')) {
            return $text;
        }

        return $this->fromOcr($absolutePath, $mimeType, $extension, $text['reason']);
    }

    /**
     * @return array{text: string, reason: string|null}
     */
    private function fromOcr(string $absolutePath, string $mimeType, string $extension, ?string $fallbackReason = null): array
    {
        try {
            $text = trim($this->ocr->extract($absolutePath, $mimeType, $extension));
        } catch (Throwable $exception) {
            $reason = $fallbackReason === null
                ? $exception->getMessage()
                : $fallbackReason.' OCR could not complete: '.$exception->getMessage();

            return $this->none($reason);
        }

        if ($text === '') {
            return $this->none($fallbackReason === null
                ? 'OCR did not detect readable text.'
                : $fallbackReason.' OCR did not detect readable text.');
        }

        return ['text' => $text, 'reason' => null];
    }

    /**
     * @return array{text: string, reason: string|null}
     */
    private function fromTextFile(string $absolutePath): array
    {
        $size = (int) filesize($absolutePath);

        if ($size > self::MAX_TEXT_BYTES) {
            return $this->none('The file is too large to read as text.');
        }

        $contents = @file_get_contents($absolutePath);

        if ($contents === false) {
            return $this->none('The text file could not be read.');
        }

        // A NUL byte in the first kilobyte is the cheapest reliable signal that
        // this is a binary wearing a .txt extension.
        if (str_contains(substr($contents, 0, 1024), "\0")) {
            return $this->none('The file is not text despite its extension.');
        }

        $text = trim($contents);

        return $text === ''
            ? $this->none('The file is empty.')
            : ['text' => $text, 'reason' => null];
    }

    /**
     * Extract plain text from a Word (.docx) archive safely via ZipArchive + XML.
     *
     * @return array{text: string, reason: string|null}
     */
    private function fromDocx(string $absolutePath): array
    {
        if (! class_exists(ZipArchive::class)) {
            return $this->none('ZIP support is unavailable to read Word documents.');
        }

        $zip = new ZipArchive;
        if ($zip->open($absolutePath) !== true) {
            return $this->none('The Word document could not be opened.');
        }

        try {
            $parts = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if ($name === 'word/document.xml' || preg_match('#^word/(header|footer)\d*\.xml$#', $name)) {
                    $xml = $zip->getFromIndex($i);
                    if (is_string($xml) && $xml !== '') {
                        $extracted = $this->extractWordXmlText($xml);
                        if ($extracted !== '') {
                            $parts[] = $extracted;
                        }
                    }
                }
            }
        } finally {
            $zip->close();
        }

        $text = trim(implode("\n\n", $parts));

        return $text === ''
            ? $this->none('The Word document contains no readable text.')
            : ['text' => $text, 'reason' => null];
    }

    private function extractWordXmlText(string $xml): string
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument;
            if (! $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                return '';
            }

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

            $lines = [];
            foreach ($xpath->query('//w:p') ?: [] as $paragraph) {
                $runs = [];
                foreach ($xpath->query('.//w:t | .//w:tab | .//w:br', $paragraph) ?: [] as $node) {
                    if ($node->localName === 'tab') {
                        $runs[] = "\t";
                    } elseif ($node->localName === 'br') {
                        $runs[] = "\n";
                    } else {
                        $runs[] = (string) $node->textContent;
                    }
                }

                $line = trim(implode('', $runs));
                if ($line !== '') {
                    $lines[] = $line;
                }
            }

            return implode("\n", $lines);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Extract plain text from an Excel (.xlsx) archive safely via ZipArchive + XML.
     *
     * @return array{text: string, reason: string|null}
     */
    private function fromXlsx(string $absolutePath): array
    {
        if (! class_exists(ZipArchive::class)) {
            return $this->none('ZIP support is unavailable to read Excel workbooks.');
        }

        $zip = new ZipArchive;
        if ($zip->open($absolutePath) !== true) {
            return $this->none('The Excel workbook could not be opened.');
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $sharedStrings = [];
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
            if (is_string($sharedXml) && $sharedXml !== '') {
                $dom = new DOMDocument;
                if ($dom->loadXML($sharedXml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                    foreach ($dom->getElementsByTagName('si') as $si) {
                        $sharedStrings[] = trim((string) $si->textContent);
                    }
                }
            }

            $rows = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (! preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                    continue;
                }

                $sheetXml = $zip->getFromIndex($i);
                if (! is_string($sheetXml) || $sheetXml === '') {
                    continue;
                }

                $dom = new DOMDocument;
                if (! $dom->loadXML($sheetXml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                    continue;
                }

                foreach ($dom->getElementsByTagName('row') as $row) {
                    $cells = [];
                    foreach ($row->getElementsByTagName('c') as $cell) {
                        $type = $cell->getAttribute('t');
                        $valNode = $cell->getElementsByTagName('v')->item(0);
                        $inlineNode = $cell->getElementsByTagName('is')->item(0);

                        if ($type === 's' && $valNode !== null) {
                            $idx = (int) $valNode->textContent;
                            $value = $sharedStrings[$idx] ?? '';
                        } elseif ($type === 'inlineStr' && $inlineNode !== null) {
                            $value = trim((string) $inlineNode->textContent);
                        } elseif ($valNode !== null) {
                            $value = trim((string) $valNode->textContent);
                        } else {
                            $value = '';
                        }

                        if ($value !== '') {
                            $cells[] = $value;
                        }
                    }

                    if ($cells !== []) {
                        $rows[] = implode(' | ', $cells);
                    }
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $zip->close();
        }

        $text = trim(implode("\n", $rows));

        return $text === ''
            ? $this->none('The Excel workbook contains no readable text.')
            : ['text' => $text, 'reason' => null];
    }

    private function isText(string $mimeType, string $extension): bool
    {
        return in_array(strtolower($mimeType), ['text/plain', 'text/csv'], true)
            || in_array($extension, ['txt', 'csv'], true);
    }

    private function isImage(string $mimeType, string $extension): bool
    {
        return str_starts_with(strtolower($mimeType), 'image/')
            && in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'tif', 'tiff', 'bmp'], true);
    }

    /**
     * @return array{text: string, reason: string}
     */
    private function none(string $reason): array
    {
        return ['text' => '', 'reason' => $reason];
    }
}
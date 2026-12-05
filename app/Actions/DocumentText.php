<?php

namespace App\Actions;

use App\Models\DocumentRevision;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use XMLReader;
use ZipArchive;

class DocumentText
{
    public function __construct(private OfficeDocumentText $office) {}

    /** @return list<string> */
    public function passages(DocumentRevision $revision): array
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($revision->path)) {
            throw new RuntimeException('The controlled file is missing.');
        }

        return $this->extract($disk->path($revision->path), $revision->filename);
    }

    /** @return list<string> */
    public function extract(string $path, string $filename): array
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $text = match ($extension) {
            'txt', 'csv' => file_get_contents($path),
            'docx' => $this->wordText($path),
            'pdf' => $this->pdfText($path),
            'xlsx', 'pptx' => $this->office->extract($path, $extension),
            default => throw new RuntimeException('Search indexing supports PDF, DOCX, XLSX, PPTX, CSV and TXT files.'),
        };

        if (! is_string($text) || ! mb_check_encoding($text, 'UTF-8')) {
            throw new RuntimeException('The file could not be read as UTF-8 text.');
        }

        $text = preg_replace('/^\x{FEFF}|\h+$/mu', '', str_replace(["\r\n", "\r", "\f"], ["\n", "\n", "\n\n"], $text)) ?? '';
        $text = trim(preg_replace('/\n{3,}/', "\n\n", $text) ?? '');
        if ($text === '') {
            throw new RuntimeException('No searchable text was found. Scanned PDFs need OCR first.');
        }
        if (mb_strlen($text) > 300_000) {
            throw new RuntimeException('The extracted text exceeds the current indexing limit.');
        }

        $passages = [];
        while (mb_strlen($text) > 1100) {
            $window = mb_substr($text, 0, 1101);
            $paragraph = mb_strrpos($window, "\n\n");
            if ($paragraph !== false && $paragraph >= 600) {
                $passages[] = mb_substr($text, 0, $paragraph);
                $text = ltrim(mb_substr($text, $paragraph));

                continue;
            }

            $cut = max((int) mb_strrpos($window, ' '), (int) mb_strrpos($window, "\n"));
            $length = $cut >= 800 ? $cut : 1100;
            $passages[] = rtrim(mb_substr($text, 0, $length));
            $text = ltrim(mb_substr($text, $length - 120));
        }
        $passages[] = $text;

        return $passages;
    }

    private function wordText(string $path): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Word indexing requires the PHP ZIP extension.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The Word document could not be opened.');
        }

        try {
            $entry = $zip->statName('word/document.xml');
            if ($entry === false || $entry['size'] > 8_000_000) {
                throw new RuntimeException('The Word document text is missing or exceeds the indexing limit.');
            }
            $xml = $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
        }

        $reader = new XMLReader;
        if (! is_string($xml) || ! $reader->XML($xml, 'UTF-8', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('The Word document text could not be read.');
        }

        $text = '';
        try {
            while ($reader->read()) {
                if ($reader->namespaceURI !== 'http://schemas.openxmlformats.org/wordprocessingml/2006/main') {
                    continue;
                }
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 't') {
                    $text .= $reader->readString();
                } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'p') {
                    $text .= "\n\n";
                }
            }
        } finally {
            $reader->close();
        }

        return $text;
    }

    private function pdfText(string $path): string
    {
        $binary = (string) config('services.ollama.pdftotext');
        if ($binary === '' && ! config('services.ollama.pdf_python')) {
            throw new RuntimeException('PDF indexing requires the pdftotext utility on the PulseIQ server.');
        }

        $python = (string) config('services.ollama.pdf_python');
        $command = $python === '' ? [$binary, '-enc', 'UTF-8', '-layout', $path, '-'] : [$python, '-I', '-c', <<<'PY'
            import sys
            from pypdf import PdfReader

            length = 0
            for page in PdfReader(sys.argv[1]).pages:
                text = (page.extract_text() or "").encode("utf-8")
                length += len(text)
                if length > 1200000:
                    sys.exit(2)
                sys.stdout.buffer.write(text + b"\n\n")
            PY, $path];

        $process = new Process($command, timeout: 15);
        try {
            $process->run();
        } catch (RuntimeException) {
            throw new RuntimeException('The PDF text extractor could not run.');
        }
        if (! $process->isSuccessful()) {
            throw new RuntimeException('The PDF could not be read. Check the file and the PDF text extractor.');
        }

        return $process->getOutput();
    }
}

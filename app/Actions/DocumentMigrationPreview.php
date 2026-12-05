<?php

namespace App\Actions;

use App\Models\ControlledDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DocumentMigrationPreview
{
    private const COLUMNS = ['code', 'title', 'revision', 'status', 'filename'];

    public function __construct(private DocumentText $text) {}

    /** @param list<UploadedFile> $files
     * @return array{total: int, ready: int, blocked: int, unused_files: list<string>, rows: list<array<string, mixed>>}
     */
    public function inspect(UploadedFile $register, array $files, bool $checkExisting = true): array
    {
        $rows = $this->readRegister($register);
        $byName = collect($files)->groupBy(fn (UploadedFile $file): string => mb_strtolower($file->getClientOriginalName()));
        $used = [];
        $extraction = [];
        $pairs = array_count_values(array_map(fn (array $row): string => $row['code'].':'.$row['revision'], $rows));
        $published = array_count_values(array_column(array_filter($rows, fn (array $row): bool => $row['status'] === 'published'), 'code'));
        $existing = $checkExisting
            ? ControlledDocument::query()->whereIn('code', array_unique(array_column($rows, 'code')))->pluck('code')->flip()
            : collect();

        foreach ($rows as &$row) {
            $issues = $this->issues($row);
            $warnings = [];
            if ($pairs[$row['code'].':'.$row['revision']] > 1) {
                $issues[] = 'This document code and revision appear more than once.';
            }
            if ($row['status'] === 'published' && ($published[$row['code']] ?? 0) > 1) {
                $issues[] = 'More than one revision is marked published for this document.';
            }
            if ($existing->has($row['code'])) {
                $issues[] = 'This document code already exists in PulseIQ.';
            }
            $name = mb_strtolower($row['filename']);
            $used[$name] = true;
            $matches = $byName->get($name, collect());
            if ($matches->count() !== 1) {
                $issues[] = $matches->isEmpty() ? 'The original file was not supplied.' : 'More than one supplied file has this name.';
            }
            if ($row['status'] === 'published') {
                $warnings[] = 'Verify the original approval evidence before importing as published.';
                if ($issues === []) {
                    $extraction[$name] ??= $this->checkSearchable($matches->first());
                    if ($extraction[$name] !== '') {
                        $issues[] = $extraction[$name];
                    }
                }
            }
            $row['issues'] = $issues;
            $row['warnings'] = $warnings;
        }
        unset($row);

        $ready = count(array_filter($rows, fn (array $row): bool => $row['issues'] === []));

        return [
            'total' => count($rows),
            'ready' => $ready,
            'blocked' => count($rows) - $ready,
            'unused_files' => array_values(array_map(fn (UploadedFile $file): string => $file->getClientOriginalName(),
                array_filter($files, fn (UploadedFile $file): bool => ! isset($used[mb_strtolower($file->getClientOriginalName())])))),
            'rows' => $rows,
        ];
    }

    /** @return list<array{record: int, code: string, title: string, revision: string, status: string, filename: string}> */
    private function readRegister(UploadedFile $register): array
    {
        $stream = fopen($register->getPathname(), 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['register' => 'The CSV register could not be read.']);
        }

        try {
            $header = fgetcsv($stream, escape: '');
            $header = is_array($header) ? array_map(fn (?string $label): string => strtolower(trim($label ?? '')), $header) : [];
            if (isset($header[0])) {
                $header[0] = trim(str_replace("\xEF\xBB\xBF", '', $header[0]));
            }
            if (count($header) !== count(array_unique($header)) || array_diff(self::COLUMNS, $header) !== []) {
                throw ValidationException::withMessages(['register' => 'Include unique code, title, revision, status and filename columns.']);
            }

            $rows = [];
            $record = 1;
            while (($cells = fgetcsv($stream, escape: '')) !== false) {
                $record++;
                if ($cells === [null]) {
                    continue;
                }
                if (count($rows) === 250 || count($cells) !== count($header)) {
                    throw ValidationException::withMessages(['register' => "CSV record {$record} has the wrong number of columns or exceeds the 250-record limit."]);
                }
                $row = array_combine($header, array_map(fn (?string $value): string => trim($value ?? ''), $cells));
                foreach (self::COLUMNS as $column) {
                    if (! mb_check_encoding($row[$column], 'UTF-8') || str_contains($row[$column], "\0")) {
                        throw ValidationException::withMessages(['register' => "CSV record {$record} must contain valid UTF-8 text."]);
                    }
                }
                $rows[] = [
                    'record' => $record,
                    'code' => mb_strtoupper($row['code']),
                    'title' => $row['title'],
                    'revision' => $row['revision'],
                    'status' => strtolower($row['status']),
                    'filename' => $row['filename'],
                ];
            }
            if ($rows === []) {
                throw ValidationException::withMessages(['register' => 'Add at least one document revision to the register.']);
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    /** @param array{code: string, title: string, revision: string, status: string, filename: string} $row
     * @return list<string>
     */
    private function issues(array $row): array
    {
        $issues = [];
        if (strlen($row['code']) > 40 || ! preg_match('/\A[A-Z0-9]+(?:[._-][A-Z0-9]+)*\z/', $row['code'])) {
            $issues[] = 'Use a valid document code of up to 40 characters.';
        }
        if ($row['title'] === '' || mb_strlen($row['title']) > 200) {
            $issues[] = 'Use a document title of up to 200 characters.';
        }
        if (! preg_match('/\A[1-9][0-9]{0,8}\z/', $row['revision'])) {
            $issues[] = 'Use a positive whole-number revision.';
        }
        if (! in_array($row['status'], ['draft', 'published', 'superseded'], true)) {
            $issues[] = 'Map the source status to draft, published or superseded.';
        }
        if (! preg_match('~\A[^/\\\\:]+\.(?:pdf|docx|xlsx|pptx|csv|txt)\z~i', $row['filename']) || mb_strlen($row['filename']) > 255) {
            $issues[] = 'Use the original supported filename without a folder path.';
        }

        return $issues;
    }

    private function checkSearchable(UploadedFile $file): string
    {
        try {
            $this->text->extract($file->getPathname(), $file->getClientOriginalName());

            return '';
        } catch (RuntimeException $exception) {
            return 'The published file cannot be indexed: '.$exception->getMessage();
        }
    }
}

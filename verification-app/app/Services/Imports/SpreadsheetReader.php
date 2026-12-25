<?php

namespace App\Services\Imports;

use DateTimeInterface;
use Generator;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\CSV\Sheet as CsvSheet;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Reader\XLSX\Sheet as XlsxSheet;
use RuntimeException;

/**
 * Reads .xlsx and .csv files with OpenSpout, one row at a time so a large
 * sheet doesn't fill memory. The first row with anything in it is the
 * header; row numbers are the ones people see in the spreadsheet.
 *
 * Cell values come back as strings or numbers; a date cell comes back as
 * "Y-m-d".
 */
final class SpreadsheetReader
{
    /**
     * @return list<string>
     */
    public function sheetNames(string $path, string $type): array
    {
        if ($type === 'csv') {
            return ['Sheet 1'];
        }

        $reader = $this->open($path, $type);
        try {
            $names = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                $names[] = $sheet->getName();
            }

            return $names;
        } finally {
            $reader->close();
        }
    }

    /**
     * The header row, as written in the file.
     *
     * @return list<string>
     */
    public function headers(string $path, string $type, ?string $sheetName): array
    {
        foreach ($this->rows($path, $type, $sheetName, includeHeader: true) as $cells) {
            return array_map(fn (string|int|float|null $cell): string => trim((string) $cell), $cells);
        }

        return [];
    }

    /**
     * Rows after the header, keyed by their row number; empty rows are left out.
     *
     * @return Generator<int, list<string|int|float|null>>
     */
    public function rows(string $path, string $type, ?string $sheetName, bool $includeHeader = false): Generator
    {
        $reader = $this->open($path, $type);

        try {
            $sheet = $this->sheet($reader, $sheetName);
            $number = 0;
            $headerSeen = false;

            foreach ($sheet->getRowIterator() as $row) {
                $number++;
                $cells = array_map(self::cell(...), $row->toArray());

                if (! self::hasContent($cells)) {
                    continue;
                }
                if (! $headerSeen) {
                    $headerSeen = true;
                    if ($includeHeader) {
                        yield $number => $cells;
                    }

                    continue;
                }

                yield $number => $cells;
            }
        } finally {
            $reader->close();
        }
    }

    private function open(string $path, string $type): CsvReader|XlsxReader
    {
        if ($type === 'csv') {
            $options = new CsvOptions;
            $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $reader = new CsvReader($options);
        } else {
            $options = new XlsxOptions;
            $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $reader = new XlsxReader($options);
        }

        $reader->open($path);

        return $reader;
    }

    private function sheet(CsvReader|XlsxReader $reader, ?string $sheetName): CsvSheet|XlsxSheet
    {
        foreach ($reader->getSheetIterator() as $sheet) {
            if ($sheetName === null || $sheet->getName() === $sheetName) {
                return $sheet;
            }
        }

        throw new RuntimeException('The chosen sheet is not in the file.');
    }

    private static function cell(mixed $value): string|int|float|null
    {
        return match (true) {
            $value === null => null,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            is_int($value), is_float($value) => $value,
            default => (string) $value,
        };
    }

    /**
     * @param  list<string|int|float|null>  $cells
     */
    private static function hasContent(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== null && trim((string) $cell) !== '') {
                return true;
            }
        }

        return false;
    }
}

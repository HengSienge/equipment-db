<?php

namespace App\Services;

use App\Models\EquipmentCategory;
use App\Models\EquipmentItem;
use App\Models\ImportLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

class EquipmentCsvImporter
{
    /**
     * @var list<string>
     */
    private const REQUIRED_HEADERS = [
        'asset_tag',
        'serial_number',
        'category_slug',
        'brand',
        'model_name',
        'condition_grade',
        'status',
        'purchased_at',
        'purchase_price',
    ];

    /**
     * Import equipment rows from a CSV file with row-level validation and error reporting.
     *
     * @return array{import_log: ImportLog, total_rows: int, imported_rows: int, failed_rows: int, errors: list<array{row: int, asset_tag: string, errors: array<string, list<string>>}>}
     */
    public function import(string $filePath, ?string $originalFilename = null): array
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new RuntimeException("CSV file not readable: {$filePath}");
        }

        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open CSV file: {$filePath}");
        }

        try {
            $rawHeaders = fgetcsv($handle, 0, ',', '"', '');
            if (! is_array($rawHeaders)) {
                throw new RuntimeException('CSV file is empty or missing headers.');
            }

            $headers = array_map(
                fn (?string $h): string => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))),
                $rawHeaders
            );

            $missingHeaders = array_values(array_diff(self::REQUIRED_HEADERS, $headers));
            if ($missingHeaders !== []) {
                throw new RuntimeException('Missing required CSV columns: '.implode(', ', $missingHeaders));
            }

            $categories = EquipmentCategory::query()->pluck('id', 'slug')->all();
            $existingAssets = EquipmentItem::query()->pluck('asset_tag')->flip()->all();
            $existingSerials = EquipmentItem::query()->pluck('serial_number')->flip()->all();

            $seenAssets = [];
            $seenSerials = [];
            $validRows = [];
            $errors = [];
            $totalRows = 0;
            $rowNumber = 1;
            $now = now();

            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $rowNumber++;
                if ($row === [null] || count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }

                $totalRows++;
                $assoc = [];
                foreach ($headers as $index => $header) {
                    $assoc[$header] = isset($row[$index]) ? trim((string) $row[$index]) : '';
                }

                $rowErrors = $this->validateRow(
                    $assoc,
                    $categories,
                    $existingAssets,
                    $existingSerials,
                    $seenAssets,
                    $seenSerials
                );

                if ($rowErrors !== []) {
                    $errors[] = [
                        'row' => $rowNumber,
                        'asset_tag' => $assoc['asset_tag'] ?: '(blank)',
                        'errors' => $rowErrors,
                    ];

                    continue;
                }

                $seenAssets[$assoc['asset_tag']] = true;
                $seenSerials[$assoc['serial_number']] = true;

                $validRows[] = [
                    'asset_tag' => $assoc['asset_tag'],
                    'serial_number' => $assoc['serial_number'],
                    'category_id' => $categories[$assoc['category_slug']],
                    'brand' => $assoc['brand'],
                    'model_name' => $assoc['model_name'],
                    'condition_grade' => $assoc['condition_grade'],
                    'status' => $assoc['status'],
                    'purchased_at' => $assoc['purchased_at'],
                    'purchase_price' => round((float) $assoc['purchase_price'], 2),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        } finally {
            fclose($handle);
        }

        DB::transaction(function () use ($validRows): void {
            foreach (array_chunk($validRows, 500) as $chunk) {
                EquipmentItem::query()->insert($chunk);
            }
        });

        $importedCount = count($validRows);
        $failedCount = count($errors);

        $importLog = ImportLog::create([
            'filename' => $originalFilename ?? basename($filePath),
            'total_rows' => $totalRows,
            'imported_rows' => $importedCount,
            'failed_rows' => $failedCount,
            'errors_json' => $errors,
        ]);

        return [
            'import_log' => $importLog,
            'total_rows' => $totalRows,
            'imported_rows' => $importedCount,
            'failed_rows' => $failedCount,
            'errors' => $errors,
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, int>  $categories
     * @param  array<string, int>  $existingAssets
     * @param  array<string, int>  $existingSerials
     * @param  array<string, bool>  $seenAssets
     * @param  array<string, bool>  $seenSerials
     * @return array<string, list<string>>
     */
    private function validateRow(
        array $row,
        array $categories,
        array $existingAssets,
        array $existingSerials,
        array $seenAssets,
        array $seenSerials,
    ): array {
        $validator = Validator::make($row, [
            'asset_tag' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9\-]+$/'],
            'serial_number' => ['required', 'string', 'max:64'],
            'category_slug' => ['required', 'string', Rule::in(array_keys($categories))],
            'brand' => ['required', 'string', 'max:60'],
            'model_name' => ['required', 'string', 'max:100'],
            'condition_grade' => ['required', Rule::in(['excellent', 'good', 'fair', 'needs_repair'])],
            'status' => ['required', Rule::in(['available', 'loaned', 'maintenance', 'retired'])],
            'purchased_at' => ['required', 'date_format:Y-m-d'],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:999999.99'],
        ]);

        $errors = $validator->errors()->toArray();

        if ($row['asset_tag'] !== '' && isset($existingAssets[$row['asset_tag']])) {
            $errors['asset_tag'][] = "Asset tag {$row['asset_tag']} already exists in database.";
        } elseif ($row['asset_tag'] !== '' && isset($seenAssets[$row['asset_tag']])) {
            $errors['asset_tag'][] = "Duplicate asset tag {$row['asset_tag']} within CSV file.";
        }

        if ($row['serial_number'] !== '' && isset($existingSerials[$row['serial_number']])) {
            $errors['serial_number'][] = "Serial number {$row['serial_number']} already exists in database.";
        } elseif ($row['serial_number'] !== '' && isset($seenSerials[$row['serial_number']])) {
            $errors['serial_number'][] = "Duplicate serial number {$row['serial_number']} within CSV file.";
        }

        return $errors;
    }
}

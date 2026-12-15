<?php

namespace App\Console\Commands;

use App\Services\EquipmentCsvImporter;
use Illuminate\Console\Command;

class ImportEquipmentCsvCommand extends Command
{
    protected $signature = 'equipment:import-csv {path : Path to CSV file}';

    protected $description = 'Import equipment items from CSV with row-level validation and error reporting';

    public function handle(EquipmentCsvImporter $importer): int
    {
        $path = (string) $this->argument('path');
        $result = $importer->import($path);

        $this->info("Processed {$result['total_rows']} rows: {$result['imported_rows']} imported, {$result['failed_rows']} failed.");

        if ($result['errors'] !== []) {
            $rows = array_map(fn (array $e) => [
                $e['row'],
                $e['asset_tag'],
                json_encode($e['errors']),
            ], $result['errors']);

            $this->table(['CSV Row', 'Asset Tag', 'Validation Errors'], $rows);
        }

        return self::SUCCESS;
    }
}

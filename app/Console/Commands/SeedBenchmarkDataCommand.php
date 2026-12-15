<?php

namespace App\Console\Commands;

use App\Services\BenchmarkSeederService;
use Illuminate\Console\Command;

class SeedBenchmarkDataCommand extends Command
{
    protected $signature = 'equipment:seed-benchmark
        {--students=5000 : Number of students to seed}
        {--items=10000 : Number of equipment items to seed}
        {--loans=40000 : Number of loans to seed}';

    protected $description = 'Bulk-seed ~55,000 normalized rows for EXPLAIN and index benchmarking';

    public function handle(BenchmarkSeederService $seeder): int
    {
        $started = microtime(true);
        $counts = $seeder->seed(
            studentCount: (int) $this->option('students'),
            itemCount: (int) $this->option('items'),
            loanCount: (int) $this->option('loans'),
        );
        $elapsed = round(microtime(true) - $started, 2);

        $this->table(['Table', 'Row Count'], collect($counts)->map(fn ($c, $t) => [$t, number_format($c)])->all());
        $this->info('Total rows: '.number_format(array_sum($counts))." seeded in {$elapsed}s.");

        return self::SUCCESS;
    }
}

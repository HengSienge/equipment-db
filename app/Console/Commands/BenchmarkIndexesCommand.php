<?php

namespace App\Console\Commands;

use App\Services\BenchmarkSeederService;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BenchmarkIndexesCommand extends Command
{
    protected $signature = 'equipment:benchmark-indexes
        {--iterations=10 : Number of timed repetitions per query}
        {--seed-if-empty : Seed 55,000+ rows first if loans table has fewer than 30,000 rows}';

    protected $description = 'Measure slow queries with EXPLAIN before and after composite indexes';

    public function handle(BenchmarkSeederService $seeder): int
    {
        if ($this->option('seed-if-empty') || DB::table('loans')->count() < 1000) {
            $this->info('Seeding benchmark dataset (~55,000 rows)...');
            $seeder->seed();
        }

        $iterations = max(1, (int) $this->option('iterations'));
        $driver = DB::getDriverName();

        $queries = [
            'Q1: Overdue loans joined with students & items' => [
                'sql' => 'SELECT l.id, l.loan_code, s.student_code, e.asset_tag, l.due_at
                          FROM loans l
                          INNER JOIN students s ON s.id = l.student_id
                          INNER JOIN equipment_items e ON e.id = l.equipment_item_id
                          WHERE l.returned_at IS NULL AND l.due_at < ?
                          ORDER BY l.due_at ASC
                          LIMIT 100',
                'mysql_ignore_hint' => 'FROM loans l IGNORE INDEX (loans_returned_due_student_idx, loans_item_returned_idx)',
                'bindings' => [now()->format('Y-m-d H:i:s')],
            ],
            'Q2: Student recent loan history (student_id = 420)' => [
                'sql' => 'SELECT l.id, l.loan_code, l.equipment_item_id, l.checked_out_at, l.status
                          FROM loans l
                          WHERE l.student_id = ? AND l.checked_out_at >= ?
                          ORDER BY l.checked_out_at DESC',
                'mysql_ignore_hint' => 'FROM loans l IGNORE INDEX (loans_student_checked_out_idx)',
                'bindings' => [420, '2026-07-01 00:00:00'],
            ],
            'Q3: Available Dell laptops/items by category' => [
                'sql' => 'SELECT e.id, e.asset_tag, e.model_name
                          FROM equipment_items e
                          WHERE e.category_id = ? AND e.status = ? AND e.brand = ?
                          ORDER BY e.id ASC
                          LIMIT 50',
                'mysql_ignore_hint' => 'FROM equipment_items e IGNORE INDEX (equipment_items_category_status_brand_idx)',
                'bindings' => [1, 'available', 'Dell'],
            ],
        ];

        if ($driver === 'mysql') {
            $beforeQueries = [];
            foreach ($queries as $label => $def) {
                $targetFrom = str_starts_with($def['mysql_ignore_hint'], 'FROM loans l')
                    ? 'FROM loans l'
                    : 'FROM equipment_items e';
                $beforeQueries[$label] = [
                    'sql' => str_replace($targetFrom, $def['mysql_ignore_hint'], $def['sql']),
                    'bindings' => $def['bindings'],
                ];
            }

            $before = $this->measureQueries($beforeQueries, $iterations, $driver);
            $after = $this->measureQueries($queries, $iterations, $driver);
        } else {
            $this->dropSqliteBenchmarkIndexes();
            $before = $this->measureQueries($queries, $iterations, $driver);
            $this->addSqliteBenchmarkIndexes();
            $after = $this->measureQueries($queries, $iterations, $driver);
        }

        $rows = [];
        foreach (array_keys($queries) as $label) {
            $bMs = $before[$label]['avg_ms'];
            $aMs = $after[$label]['avg_ms'];
            $speedup = $aMs > 0 ? round($bMs / $aMs, 2).'x' : 'n/a';
            $rows[] = [
                $label,
                number_format($bMs, 3).' ms',
                $before[$label]['plan'],
                number_format($aMs, 3).' ms',
                $after[$label]['plan'],
                $speedup,
            ];
        }

        $this->table(
            ['Query', 'Before Avg', 'Before Plan', 'After Avg', 'After Plan', 'Speedup'],
            $rows
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array{sql: string, bindings: list<mixed>}>  $queries
     * @return array<string, array{avg_ms: float, plan: string}>
     */
    private function measureQueries(array $queries, int $iterations, string $driver): array
    {
        $results = [];

        foreach ($queries as $label => $def) {
            $explainPrefix = $driver === 'sqlite' ? 'EXPLAIN QUERY PLAN ' : 'EXPLAIN ';
            $planRows = DB::select($explainPrefix.$def['sql'], $def['bindings']);
            $planSummary = collect($planRows)
                ->map(function (object $r) use ($driver): string {
                    if ($driver === 'sqlite') {
                        return (string) ($r->detail ?? json_encode($r));
                    }

                    return sprintf(
                        '%s (%s, key=%s, rows=%s)',
                        $r->table ?? '?',
                        $r->type ?? '?',
                        $r->key ?? 'NULL',
                        $r->rows ?? '?'
                    );
                })
                ->implode(' | ');

            // Warm-up run
            DB::select($def['sql'], $def['bindings']);

            $totalMs = 0.0;
            for ($i = 0; $i < $iterations; $i++) {
                $t0 = hrtime(true);
                DB::select($def['sql'], $def['bindings']);
                $totalMs += (hrtime(true) - $t0) / 1_000_000;
            }

            $results[$label] = [
                'avg_ms' => $totalMs / $iterations,
                'plan' => $planSummary,
            ];
        }

        return $results;
    }

    private function dropSqliteBenchmarkIndexes(): void
    {
        $dropIfExists = function (string $table, string $index): void {
            try {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($index));
            } catch (\Throwable) {
                // Index may already be dropped.
            }
        };

        $dropIfExists('loans', 'loans_returned_due_student_idx');
        $dropIfExists('loans', 'loans_student_checked_out_idx');
        $dropIfExists('loans', 'loans_item_returned_idx');
        $dropIfExists('equipment_items', 'equipment_items_category_status_brand_idx');
        $dropIfExists('students', 'students_dept_active_idx');
    }

    private function addSqliteBenchmarkIndexes(): void
    {
        try {
            Schema::table('loans', function (Blueprint $table) {
                $table->index(['returned_at', 'due_at', 'student_id'], 'loans_returned_due_student_idx');
                $table->index(['student_id', 'checked_out_at'], 'loans_student_checked_out_idx');
                $table->index(['equipment_item_id', 'returned_at'], 'loans_item_returned_idx');
            });
            Schema::table('equipment_items', function (Blueprint $table) {
                $table->index(['category_id', 'status', 'brand'], 'equipment_items_category_status_brand_idx');
            });
            Schema::table('students', function (Blueprint $table) {
                $table->index(['department_id', 'is_active'], 'students_dept_active_idx');
            });
        } catch (\Throwable) {
            // Indexes already exist.
        }
    }
}

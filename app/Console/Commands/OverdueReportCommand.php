<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class OverdueReportCommand extends Command
{
    protected $signature = 'equipment:overdue-report {--department= : Optional department code filter (e.g. CS)}';

    protected $description = 'Display overdue equipment loans from the SQL view / stored procedure';

    public function handle(): int
    {
        $department = $this->option('department');

        if (DB::getDriverName() === 'mysql') {
            $rows = DB::select('CALL sp_overdue_items_report(?)', [$department ?: null]);
        } else {
            $query = DB::table('overdue_equipment_loans_view')->orderBy('due_at');
            if ($department) {
                $query->where('department_code', strtoupper((string) $department));
            }
            $rows = $query->get()->all();
        }

        if ($rows === []) {
            $this->info('No overdue equipment loans found.');

            return self::SUCCESS;
        }

        $tableRows = array_map(fn (object $r) => [
            $r->loan_code,
            $r->student_code,
            $r->student_name,
            $r->department_code,
            $r->asset_tag,
            $r->category_name,
            $r->due_at,
        ], $rows);

        $this->table(
            ['Loan Code', 'Student', 'Name', 'Dept', 'Asset Tag', 'Category', 'Due At'],
            $tableRows
        );

        return self::SUCCESS;
    }
}

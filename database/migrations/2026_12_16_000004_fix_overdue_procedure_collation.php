<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $charset = (string) config('database.connections.mysql.charset', 'utf8mb4');
            $collation = (string) config('database.connections.mysql.collation', 'utf8mb4_unicode_ci');

            DB::unprepared('DROP PROCEDURE IF EXISTS sp_overdue_items_report');
            DB::unprepared(<<<SQL
CREATE PROCEDURE sp_overdue_items_report(IN p_department_code VARCHAR(16) CHARACTER SET {$charset} COLLATE {$collation})
BEGIN
    SELECT
        loan_id,
        loan_code,
        student_code,
        student_name,
        student_email,
        department_code,
        asset_tag,
        brand,
        model_name,
        category_name,
        checked_out_at,
        due_at,
        TIMESTAMPDIFF(DAY, due_at, NOW()) AS days_overdue
    FROM overdue_equipment_loans_view
    WHERE p_department_code IS NULL OR department_code = p_department_code
    ORDER BY due_at ASC;
END
SQL);
        }
    }

    public function down(): void
    {
        // Procedure lifecycle is managed by 2026_12_15_000002_create_overdue_report_view_and_procedure.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP VIEW IF EXISTS overdue_equipment_loans_view');

        DB::statement(<<<'SQL'
CREATE VIEW overdue_equipment_loans_view AS
SELECT
    l.id AS loan_id,
    l.loan_code,
    s.student_code,
    s.full_name AS student_name,
    s.email AS student_email,
    d.code AS department_code,
    d.name AS department_name,
    e.asset_tag,
    e.brand,
    e.model_name,
    c.slug AS category_slug,
    c.name AS category_name,
    l.checked_out_at,
    l.due_at
FROM loans l
INNER JOIN students s ON s.id = l.student_id
INNER JOIN departments d ON d.id = s.department_id
INNER JOIN equipment_items e ON e.id = l.equipment_item_id
INNER JOIN equipment_categories c ON c.id = e.category_id
WHERE l.returned_at IS NULL
  AND l.due_at < CURRENT_TIMESTAMP
SQL);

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
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP PROCEDURE IF EXISTS sp_overdue_items_report');
        }

        DB::statement('DROP VIEW IF EXISTS overdue_equipment_loans_view');
    }
};

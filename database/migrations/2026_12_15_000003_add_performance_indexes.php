<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        // Ensure standalone FK indexes exist before dropping composite indexes in MySQL InnoDB (error 1553).
        if ($driver === 'mysql') {
            $this->ensureIndex('students', 'department_id', 'students_department_id_foreign');
            $this->ensureIndex('equipment_items', 'category_id', 'equipment_items_category_id_foreign');
            $this->ensureIndex('loans', 'student_id', 'loans_student_id_foreign');
            $this->ensureIndex('loans', 'equipment_item_id', 'loans_equipment_item_id_foreign');
        }

        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex('students_dept_active_idx');
        });

        Schema::table('equipment_items', function (Blueprint $table) {
            $table->dropIndex('equipment_items_category_status_brand_idx');
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->dropIndex('loans_returned_due_student_idx');
            $table->dropIndex('loans_student_checked_out_idx');
            $table->dropIndex('loans_item_returned_idx');
        });
    }

    private function ensureIndex(string $table, string $column, string $indexName): void
    {
        $exists = DB::selectOne(
            'SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$table, $indexName]
        );

        if ($exists === null) {
            Schema::table($table, fn (Blueprint $t) => $t->index($column, $indexName));
        }
    }
};

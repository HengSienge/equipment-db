<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
};

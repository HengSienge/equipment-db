<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name', 120)->unique();
            $table->string('building', 80);
            $table->timestamps();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('student_code', 24)->unique();
            $table->string('full_name', 120);
            $table->string('email', 190)->unique();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->unsignedTinyInteger('academic_year');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('equipment_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 80)->unique();
            $table->unsignedTinyInteger('default_loan_days');
            $table->timestamps();
        });

        Schema::create('equipment_items', function (Blueprint $table) {
            $table->id();
            $table->string('asset_tag', 32)->unique();
            $table->string('serial_number', 64)->unique();
            $table->foreignId('category_id')->constrained('equipment_categories')->restrictOnDelete();
            $table->string('brand', 60);
            $table->string('model_name', 100);
            $table->string('condition_grade', 24)->default('good');
            $table->string('status', 24)->default('available');
            $table->date('purchased_at');
            $table->decimal('purchase_price', 10, 2);
            $table->timestamps();
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->string('loan_code', 32)->unique();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('equipment_item_id')->constrained('equipment_items')->restrictOnDelete();
            $table->dateTime('checked_out_at');
            $table->dateTime('due_at');
            $table->dateTime('returned_at')->nullable();
            $table->string('status', 24)->default('active');
            $table->text('checkout_notes')->nullable();
            $table->string('return_condition', 24)->nullable();
            $table->timestamps();
        });

        Schema::create('import_logs', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 255);
            $table->unsignedInteger('total_rows');
            $table->unsignedInteger('imported_rows');
            $table->unsignedInteger('failed_rows');
            $table->json('errors_json')->nullable();
            $table->timestamps();
        });

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE students ADD CONSTRAINT chk_students_academic_year CHECK (academic_year BETWEEN 1 AND 6)');
            DB::statement('ALTER TABLE equipment_categories ADD CONSTRAINT chk_categories_loan_days CHECK (default_loan_days > 0)');
            DB::statement("ALTER TABLE equipment_items ADD CONSTRAINT chk_items_condition CHECK (condition_grade IN ('excellent', 'good', 'fair', 'needs_repair'))");
            DB::statement("ALTER TABLE equipment_items ADD CONSTRAINT chk_items_status CHECK (status IN ('available', 'loaned', 'maintenance', 'retired'))");
            DB::statement('ALTER TABLE equipment_items ADD CONSTRAINT chk_items_price CHECK (purchase_price >= 0)');
            DB::statement("ALTER TABLE loans ADD CONSTRAINT chk_loans_status CHECK (status IN ('active', 'returned', 'overdue', 'lost'))");
            DB::statement('ALTER TABLE loans ADD CONSTRAINT chk_loans_dates CHECK (due_at > checked_out_at)');

            // Generated column enforces at the storage engine level that at most one open loan exists per equipment item.
            DB::statement('ALTER TABLE loans ADD COLUMN active_item_lock BIGINT UNSIGNED GENERATED ALWAYS AS (IF(returned_at IS NULL, equipment_item_id, NULL)) VIRTUAL');
            DB::statement('CREATE UNIQUE INDEX uq_loans_active_item ON loans (active_item_lock)');
        } elseif ($driver === 'sqlite') {
            // Partial unique index enforces at most one active loan per equipment item in SQLite.
            DB::statement('CREATE UNIQUE INDEX uq_loans_active_item ON loans (equipment_item_id) WHERE returned_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('import_logs');
        Schema::dropIfExists('loans');
        Schema::dropIfExists('equipment_items');
        Schema::dropIfExists('equipment_categories');
        Schema::dropIfExists('students');
        Schema::dropIfExists('departments');
    }
};

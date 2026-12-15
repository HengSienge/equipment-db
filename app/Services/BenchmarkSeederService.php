<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class BenchmarkSeederService
{
    /**
     * Bulk-seed ~55,000 normalized rows (departments, categories, students, items, loans).
     *
     * @return array<string, int>
     */
    public function seed(
        int $studentCount = 5000,
        int $itemCount = 10000,
        int $loanCount = 40000,
    ): array {
        $now = now()->format('Y-m-d H:i:s');

        DB::table('departments')->upsert([
            ['code' => 'CS', 'name' => 'Computer Science', 'building' => 'STEM Hall', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'EE', 'name' => 'Electrical Engineering', 'building' => 'Engineering Block', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'ME', 'name' => 'Mechanical Engineering', 'building' => 'Engineering Block', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'MEDIA', 'name' => 'Digital Media & Design', 'building' => 'Arts Center', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'BUS', 'name' => 'Business Administration', 'building' => 'Main Hall', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'BIO', 'name' => 'Biotechnology', 'building' => 'Life Sciences', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'MATH', 'name' => 'Applied Mathematics', 'building' => 'STEM Hall', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'PHYS', 'name' => 'Physics', 'building' => 'STEM Hall', 'created_at' => $now, 'updated_at' => $now],
        ], ['code'], ['name', 'building', 'updated_at']);

        DB::table('equipment_categories')->upsert([
            ['slug' => 'laptop', 'name' => 'Laptops', 'default_loan_days' => 7, 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'projector', 'name' => 'Projectors', 'default_loan_days' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'cable', 'name' => 'Cables & Adapters', 'default_loan_days' => 5, 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'camera', 'name' => 'Cameras & Tripods', 'default_loan_days' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'audio', 'name' => 'Audio Microphones', 'default_loan_days' => 4, 'created_at' => $now, 'updated_at' => $now],
        ], ['slug'], ['name', 'default_loan_days', 'updated_at']);

        $departmentIds = DB::table('departments')->pluck('id')->all();
        $categoryIds = DB::table('equipment_categories')->pluck('id')->all();

        $existingStudents = DB::table('students')->count();
        if ($existingStudents < $studentCount) {
            $rows = [];
            for ($i = $existingStudents + 1; $i <= $studentCount; $i++) {
                $rows[] = [
                    'student_code' => sprintf('STU-%06d', $i),
                    'full_name' => "Student {$i}",
                    'email' => "student{$i}@campus.edu",
                    'department_id' => $departmentIds[$i % count($departmentIds)],
                    'academic_year' => ($i % 4) + 1,
                    'is_active' => ($i % 20) !== 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($rows) === 1000) {
                    DB::table('students')->insert($rows);
                    $rows = [];
                }
            }
            if ($rows !== []) {
                DB::table('students')->insert($rows);
            }
        }

        $brands = ['Dell', 'Lenovo', 'Apple', 'Epson', 'Anker', 'Sony', 'Logitech'];
        $grades = ['excellent', 'good', 'good', 'fair'];
        $existingItems = DB::table('equipment_items')->count();
        if ($existingItems < $itemCount) {
            $rows = [];
            for ($i = $existingItems + 1; $i <= $itemCount; $i++) {
                $rows[] = [
                    'asset_tag' => sprintf('AST-%06d', $i),
                    'serial_number' => sprintf('SN-%08d', $i),
                    'category_id' => $categoryIds[$i % count($categoryIds)],
                    'brand' => $brands[$i % count($brands)],
                    'model_name' => 'Model-'.(($i % 50) + 1),
                    'condition_grade' => $grades[$i % count($grades)],
                    'status' => 'available',
                    'purchased_at' => '2025-01-15',
                    'purchase_price' => 45.00 + (($i % 20) * 65.00),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($rows) === 1000) {
                    DB::table('equipment_items')->insert($rows);
                    $rows = [];
                }
            }
            if ($rows !== []) {
                DB::table('equipment_items')->insert($rows);
            }
        }

        $studentIds = DB::table('students')->orderBy('id')->pluck('id')->all();
        $itemIds = DB::table('equipment_items')->orderBy('id')->pluck('id')->all();
        $existingLoans = DB::table('loans')->count();
        $activeItemOffset = (int) floor($itemCount * 0.92); // Last 8% get a single active/overdue loan.
        $baseTimestamp = strtotime('2026-06-01 09:00:00');

        if ($existingLoans < $loanCount) {
            $rows = [];
            for ($i = $existingLoans + 1; $i <= $loanCount; $i++) {
                $isActiveTail = $i > ($loanCount - ($itemCount - $activeItemOffset));
                if ($isActiveTail) {
                    $itemIndex = $activeItemOffset + ($i - ($loanCount - ($itemCount - $activeItemOffset))) - 1;
                    $itemId = $itemIds[min($itemIndex, count($itemIds) - 1)];
                    $checkedOutTs = strtotime('2026-11-20 10:00:00') + (($i % 10) * 3600);
                    $dueTs = ($i % 3 === 0)
                        ? strtotime('2026-12-05 17:00:00') // Overdue
                        : strtotime('2026-12-28 17:00:00');
                    $returnedAt = null;
                    $status = ($dueTs < time()) ? 'overdue' : 'active';
                } else {
                    $itemId = $itemIds[$i % $activeItemOffset];
                    $checkedOutTs = $baseTimestamp + (($i % 150) * 86400);
                    $dueTs = $checkedOutTs + (7 * 86400);
                    $returnedAt = date('Y-m-d H:i:s', $checkedOutTs + (4 * 86400));
                    $status = 'returned';
                }

                $rows[] = [
                    'loan_code' => sprintf('LN-%07d', $i),
                    'student_id' => $studentIds[$i % count($studentIds)],
                    'equipment_item_id' => $itemId,
                    'checked_out_at' => date('Y-m-d H:i:s', $checkedOutTs),
                    'due_at' => date('Y-m-d H:i:s', $dueTs),
                    'returned_at' => $returnedAt,
                    'status' => $status,
                    'checkout_notes' => null,
                    'return_condition' => $returnedAt !== null ? 'good' : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($rows) === 1000) {
                    DB::table('loans')->insert($rows);
                    $rows = [];
                }
            }
            if ($rows !== []) {
                DB::table('loans')->insert($rows);
            }
        }

        return [
            'departments' => DB::table('departments')->count(),
            'categories' => DB::table('equipment_categories')->count(),
            'students' => DB::table('students')->count(),
            'equipment_items' => DB::table('equipment_items')->count(),
            'loans' => DB::table('loans')->count(),
        ];
    }
}

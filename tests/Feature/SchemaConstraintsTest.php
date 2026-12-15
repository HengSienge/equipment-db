<?php

use App\Models\Department;
use App\Models\EquipmentCategory;
use App\Models\EquipmentItem;
use App\Models\Loan;
use App\Models\Student;
use Illuminate\Database\QueryException;

it('enforces unique active loan per item and foreign key delete restrictions', function () {
    $dept = Department::create(['code' => 'ME', 'name' => 'Mechanical Engineering', 'building' => 'Eng']);
    $cat = EquipmentCategory::create(['slug' => 'laptop', 'name' => 'Laptops', 'default_loan_days' => 7]);
    $student = Student::create(['student_code' => 'STU-901', 'full_name' => 'Test Student', 'email' => 'test901@campus.edu', 'department_id' => $dept->id, 'academic_year' => 1]);
    $item = EquipmentItem::create(['asset_tag' => 'AST-901', 'serial_number' => 'SN-901', 'category_id' => $cat->id, 'brand' => 'Dell', 'model_name' => 'XPS 13', 'condition_grade' => 'good', 'status' => 'loaned', 'purchased_at' => '2026-01-01', 'purchase_price' => 1200]);

    Loan::create([
        'loan_code' => 'LN-901-A',
        'student_id' => $student->id,
        'equipment_item_id' => $item->id,
        'checked_out_at' => now()->subDay(),
        'due_at' => now()->addDays(6),
        'returned_at' => null,
        'status' => 'active',
    ]);

    // Even bypassing LoanService, DB unique constraint prevents two open loans on the same item.
    expect(fn () => Loan::create([
        'loan_code' => 'LN-901-B',
        'student_id' => $student->id,
        'equipment_item_id' => $item->id,
        'checked_out_at' => now(),
        'due_at' => now()->addDays(6),
        'returned_at' => null,
        'status' => 'active',
    ]))->toThrow(QueryException::class);

    // Restrict delete prevents removing an item that has historical loan records.
    expect(fn () => $item->delete())->toThrow(QueryException::class);
});

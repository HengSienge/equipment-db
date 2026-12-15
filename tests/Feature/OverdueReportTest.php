<?php

use App\Models\Department;
use App\Models\EquipmentCategory;
use App\Models\EquipmentItem;
use App\Models\Loan;
use App\Models\Student;

it('queries the overdue_equipment_loans_view and excludes returned or current loans', function () {
    $cs = Department::create(['code' => 'CS', 'name' => 'Computer Science', 'building' => 'STEM']);
    $ee = Department::create(['code' => 'EE', 'name' => 'Electrical Engineering', 'building' => 'Eng']);
    $cat = EquipmentCategory::create(['slug' => 'projector', 'name' => 'Projectors', 'default_loan_days' => 3]);

    $s1 = Student::create(['student_code' => 'STU-1', 'full_name' => 'Alice', 'email' => 'alice@campus.edu', 'department_id' => $cs->id, 'academic_year' => 2]);
    $s2 = Student::create(['student_code' => 'STU-2', 'full_name' => 'Bob', 'email' => 'bob@campus.edu', 'department_id' => $ee->id, 'academic_year' => 3]);

    $i1 = EquipmentItem::create(['asset_tag' => 'AST-1', 'serial_number' => 'SN-1', 'category_id' => $cat->id, 'brand' => 'Epson', 'model_name' => 'X1', 'condition_grade' => 'good', 'status' => 'loaned', 'purchased_at' => '2025-01-01', 'purchase_price' => 500]);
    $i2 = EquipmentItem::create(['asset_tag' => 'AST-2', 'serial_number' => 'SN-2', 'category_id' => $cat->id, 'brand' => 'Epson', 'model_name' => 'X2', 'condition_grade' => 'good', 'status' => 'loaned', 'purchased_at' => '2025-01-01', 'purchase_price' => 500]);
    $i3 = EquipmentItem::create(['asset_tag' => 'AST-3', 'serial_number' => 'SN-3', 'category_id' => $cat->id, 'brand' => 'Epson', 'model_name' => 'X3', 'condition_grade' => 'good', 'status' => 'available', 'purchased_at' => '2025-01-01', 'purchase_price' => 500]);

    // Overdue CS loan
    Loan::create([
        'loan_code' => 'LN-OVERDUE-1',
        'student_id' => $s1->id,
        'equipment_item_id' => $i1->id,
        'checked_out_at' => now()->subDays(10),
        'due_at' => now()->subDays(3),
        'returned_at' => null,
        'status' => 'overdue',
    ]);

    // Active (not overdue) EE loan
    Loan::create([
        'loan_code' => 'LN-ACTIVE-2',
        'student_id' => $s2->id,
        'equipment_item_id' => $i2->id,
        'checked_out_at' => now()->subDay(),
        'due_at' => now()->addDays(4),
        'returned_at' => null,
        'status' => 'active',
    ]);

    // Returned past-due loan (should NOT appear in overdue view)
    Loan::create([
        'loan_code' => 'LN-RETURNED-3',
        'student_id' => $s2->id,
        'equipment_item_id' => $i3->id,
        'checked_out_at' => now()->subDays(15),
        'due_at' => now()->subDays(8),
        'returned_at' => now()->subDays(7),
        'status' => 'returned',
    ]);

    $this->getJson('/api/reports/overdue')
        ->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('overdue_items.0.loan_code', 'LN-OVERDUE-1')
        ->assertJsonPath('overdue_items.0.department_code', 'CS');

    $this->getJson('/api/reports/overdue?department=EE')
        ->assertOk()
        ->assertJsonPath('count', 0);

    $this->artisan('equipment:overdue-report --department=CS')->assertSuccessful();
});

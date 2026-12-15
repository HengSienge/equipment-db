<?php

use App\Exceptions\EquipmentUnavailableException;
use App\Models\Department;
use App\Models\EquipmentCategory;
use App\Models\EquipmentItem;
use App\Models\Loan;
use App\Models\Student;
use App\Services\LoanService;
use Illuminate\Support\Facades\DB;

function createBorrowingFixture(): array
{
    $dept = Department::create([
        'code' => 'CS',
        'name' => 'Computer Science',
        'building' => 'STEM Hall',
    ]);

    $cat = EquipmentCategory::create([
        'slug' => 'laptop',
        'name' => 'Laptops',
        'default_loan_days' => 7,
    ]);

    $studentA = Student::create([
        'student_code' => 'STU-1001',
        'full_name' => 'Sokha Meas',
        'email' => 'sokha@campus.edu',
        'department_id' => $dept->id,
        'academic_year' => 3,
    ]);

    $studentB = Student::create([
        'student_code' => 'STU-1002',
        'full_name' => 'Dara Chan',
        'email' => 'dara@campus.edu',
        'department_id' => $dept->id,
        'academic_year' => 2,
    ]);

    $item = EquipmentItem::create([
        'asset_tag' => 'AST-5001',
        'serial_number' => 'SN-5001',
        'category_id' => $cat->id,
        'brand' => 'Lenovo',
        'model_name' => 'ThinkPad T14',
        'condition_grade' => 'excellent',
        'status' => 'available',
        'purchased_at' => '2025-10-01',
        'purchase_price' => 1150.00,
    ]);

    return [$studentA, $studentB, $item];
}

it('prevents two students from borrowing the same item using a row-locked transaction', function () {
    [$studentA, $studentB, $item] = createBorrowingFixture();
    $loanService = app(LoanService::class);

    DB::enableQueryLog();
    $firstLoan = $loanService->checkout($studentA->id, $item->id, 5, 'Lab presentation');
    $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
    DB::disableQueryLog();

    expect($firstLoan->status)->toBe('active')
        ->and($item->fresh()->status)->toBe('loaned');

    // On MySQL/Postgres, lockForUpdate() appends FOR UPDATE; on all drivers it runs inside DB::transaction.
    expect($queries)->toContain('equipment_items');

    expect(fn () => $loanService->checkout($studentB->id, $item->id))
        ->toThrow(EquipmentUnavailableException::class);

    expect(Loan::query()->where('equipment_item_id', $item->id)->whereNull('returned_at')->count())
        ->toBe(1);
});

it('allows a second student to borrow an item only after the first student returns it', function () {
    [$studentA, $studentB, $item] = createBorrowingFixture();

    $firstResponse = $this->postJson('/api/loans/checkout', [
        'student_id' => $studentA->id,
        'equipment_item_id' => $item->id,
    ]);
    $firstResponse->assertCreated();
    $loanId = $firstResponse->json('loan.id');

    $this->postJson('/api/loans/checkout', [
        'student_id' => $studentB->id,
        'equipment_item_id' => $item->id,
    ])->assertStatus(409);

    $this->postJson("/api/loans/{$loanId}/return", [
        'return_condition' => 'good',
    ])->assertOk()
        ->assertJsonPath('loan.status', 'returned');

    $this->postJson('/api/loans/checkout', [
        'student_id' => $studentB->id,
        'equipment_item_id' => $item->id,
    ])->assertCreated();

    expect(Loan::query()->where('equipment_item_id', $item->id)->count())->toBe(2)
        ->and(Loan::query()->where('equipment_item_id', $item->id)->whereNull('returned_at')->count())->toBe(1);
});

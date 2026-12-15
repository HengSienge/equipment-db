<?php

namespace App\Services;

use App\Exceptions\EquipmentUnavailableException;
use App\Models\EquipmentItem;
use App\Models\Loan;
use App\Models\Student;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LoanService
{
    /**
     * Atomically check out an equipment item to a student using pessimistic row locking.
     */
    public function checkout(int $studentId, int $equipmentItemId, ?int $loanDays = null, ?string $notes = null): Loan
    {
        try {
            return DB::transaction(function () use ($studentId, $equipmentItemId, $loanDays, $notes): Loan {
                $student = Student::query()->whereKey($studentId)->firstOrFail();
                if (! $student->is_active) {
                    throw new EquipmentUnavailableException("Student {$student->student_code} is inactive.");
                }

                // Acquire an exclusive row lock (SELECT ... FOR UPDATE) so concurrent transactions wait.
                $item = EquipmentItem::query()
                    ->with('category')
                    ->whereKey($equipmentItemId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($item->status !== 'available') {
                    throw new EquipmentUnavailableException(
                        "Equipment {$item->asset_tag} is currently {$item->status} and cannot be borrowed."
                    );
                }

                $hasOpenLoan = Loan::query()
                    ->where('equipment_item_id', $item->id)
                    ->whereNull('returned_at')
                    ->exists();

                if ($hasOpenLoan) {
                    throw new EquipmentUnavailableException(
                        "Equipment {$item->asset_tag} already has an active unreturned loan."
                    );
                }

                $days = max(1, $loanDays ?? $item->category->default_loan_days);
                $checkedOutAt = now();
                $dueAt = $checkedOutAt->addDays($days);

                $loan = Loan::create([
                    'loan_code' => 'LN-'.strtoupper(Str::random(10)),
                    'student_id' => $student->id,
                    'equipment_item_id' => $item->id,
                    'checked_out_at' => $checkedOutAt,
                    'due_at' => $dueAt,
                    'status' => 'active',
                    'checkout_notes' => $notes,
                ]);

                $item->forceFill(['status' => 'loaned'])->save();

                return $loan->load(['student', 'equipmentItem']);
            }, 3);
        } catch (QueryException $e) {
            // Catch unique active-loan index violations if two transactions race under non-locking drivers.
            if (str_contains(strtolower($e->getMessage()), 'unique') || str_contains($e->getMessage(), 'uq_loans_active_item')) {
                throw new EquipmentUnavailableException('Equipment already has an active loan.', 0, $e);
            }

            throw $e;
        }
    }

    /**
     * Atomically return a borrowed item and restore inventory status.
     */
    public function returnItem(int $loanId, string $returnCondition = 'good'): Loan
    {
        return DB::transaction(function () use ($loanId, $returnCondition): Loan {
            $loan = Loan::query()->whereKey($loanId)->lockForUpdate()->firstOrFail();

            if ($loan->returned_at !== null) {
                throw new EquipmentUnavailableException("Loan {$loan->loan_code} has already been returned.");
            }

            $item = EquipmentItem::query()->whereKey($loan->equipment_item_id)->lockForUpdate()->firstOrFail();

            $loan->forceFill([
                'returned_at' => now(),
                'status' => 'returned',
                'return_condition' => $returnCondition,
            ])->save();

            $item->forceFill([
                'condition_grade' => $returnCondition,
                'status' => $returnCondition === 'needs_repair' ? 'maintenance' : 'available',
            ])->save();

            return $loan->fresh(['student', 'equipmentItem']);
        });
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\EquipmentUnavailableException;
use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Services\LoanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LoanController extends Controller
{
    public function checkout(Request $request, LoanService $loanService): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'equipment_item_id' => ['required', 'integer', 'exists:equipment_items,id'],
            'loan_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'checkout_notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $loan = $loanService->checkout(
                studentId: (int) $validated['student_id'],
                equipmentItemId: (int) $validated['equipment_item_id'],
                loanDays: isset($validated['loan_days']) ? (int) $validated['loan_days'] : null,
                notes: $validated['checkout_notes'] ?? null,
            );

            return response()->json(['loan' => $loan], 201);
        } catch (EquipmentUnavailableException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }
    }

    public function returnItem(Request $request, Loan $loan, LoanService $loanService): JsonResponse
    {
        $validated = $request->validate([
            'return_condition' => ['nullable', 'in:excellent,good,fair,needs_repair'],
        ]);

        try {
            $updated = $loanService->returnItem(
                loanId: $loan->id,
                returnCondition: $validated['return_condition'] ?? 'good',
            );

            return response()->json(['loan' => $updated]);
        } catch (EquipmentUnavailableException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }
    }

    public function overdueReport(Request $request): JsonResponse
    {
        $department = $request->string('department')->toString();

        if (DB::getDriverName() === 'mysql') {
            $rows = DB::select('CALL sp_overdue_items_report(?)', [$department !== '' ? strtoupper($department) : null]);
        } else {
            $query = DB::table('overdue_equipment_loans_view')->orderBy('due_at');
            if ($department !== '') {
                $query->where('department_code', strtoupper($department));
            }
            $rows = $query->get()->all();
        }

        return response()->json([
            'count' => count($rows),
            'overdue_items' => $rows,
        ]);
    }
}

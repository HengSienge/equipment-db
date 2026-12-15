<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EquipmentItem;
use App\Services\EquipmentCsvImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EquipmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = EquipmentItem::query()->with('category')->orderBy('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        return response()->json($query->paginate(20));
    }

    public function import(Request $request, EquipmentCsvImporter $importer): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $uploaded = $request->file('file');
        $result = $importer->import(
            filePath: $uploaded->getRealPath(),
            originalFilename: $uploaded->getClientOriginalName(),
        );

        return response()->json($result, $result['imported_rows'] > 0 ? 200 : 422);
    }
}

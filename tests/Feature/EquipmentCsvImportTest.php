<?php

use App\Models\EquipmentCategory;
use App\Models\EquipmentItem;
use App\Models\ImportLog;
use App\Services\EquipmentCsvImporter;
use Illuminate\Http\UploadedFile;

it('imports valid csv rows and reports row-level validation and duplicate errors', function () {
    $cat = EquipmentCategory::create([
        'slug' => 'cable',
        'name' => 'Cables & Adapters',
        'default_loan_days' => 5,
    ]);

    EquipmentItem::create([
        'asset_tag' => 'AST-EXISTING',
        'serial_number' => 'SN-EXISTING',
        'category_id' => $cat->id,
        'brand' => 'Anker',
        'model_name' => 'USB-C Hub',
        'condition_grade' => 'good',
        'status' => 'available',
        'purchased_at' => '2025-05-01',
        'purchase_price' => 35.00,
    ]);

    $csv = implode("\n", [
        'asset_tag,serial_number,category_slug,brand,model_name,condition_grade,status,purchased_at,purchase_price',
        'AST-NEW-01,SN-NEW-01,cable,Anker,HDMI 2.1,excellent,available,2026-01-15,19.99',
        'AST-EXISTING,SN-DUP-DB,cable,Anker,HDMI 2.1,good,available,2026-01-15,19.99',
        'AST-NEW-01,SN-DUP-CSV,cable,Anker,HDMI 2.1,good,available,2026-01-15,19.99',
        'AST-BAD-CAT,SN-BAD-CAT,spaceship,BrandX,ModelY,invalid_grade,available,not-a-date,-5',
    ]);

    $file = UploadedFile::fake()->createWithContent('batch.csv', $csv);

    $response = $this->post('/api/equipment/import', ['file' => $file]);
    $response->assertOk()
        ->assertJsonPath('total_rows', 4)
        ->assertJsonPath('imported_rows', 1)
        ->assertJsonPath('failed_rows', 3);

    expect($response->json('errors'))->toHaveCount(3)
        ->and($response->json('errors.0.row'))->toBe(3)
        ->and($response->json('errors.1.row'))->toBe(4)
        ->and($response->json('errors.2.row'))->toBe(5);

    expect(EquipmentItem::query()->where('asset_tag', 'AST-NEW-01')->exists())->toBeTrue();
    expect(ImportLog::query()->firstOrFail()->failed_rows)->toBe(3);

    // Only 'cable' category exists in this test fixture, so 1 row imports and 2 fail category validation.
    $sampleResult = app(EquipmentCsvImporter::class)->import(storage_path('samples/equipment_sample.csv'));
    expect($sampleResult['total_rows'])->toBe(3)
        ->and($sampleResult['imported_rows'])->toBe(1)
        ->and($sampleResult['failed_rows'])->toBe(2);
});

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EquipmentItem extends Model
{
    protected $fillable = [
        'asset_tag',
        'serial_number',
        'category_id',
        'brand',
        'model_name',
        'condition_grade',
        'status',
        'purchased_at',
        'purchase_price',
    ];

    protected function casts(): array
    {
        return [
            'purchased_at' => 'date',
            'purchase_price' => 'float',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EquipmentCategory::class, 'category_id');
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EquipmentCategory extends Model
{
    protected $fillable = ['slug', 'name', 'default_loan_days'];

    protected function casts(): array
    {
        return [
            'default_loan_days' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(EquipmentItem::class, 'category_id');
    }
}

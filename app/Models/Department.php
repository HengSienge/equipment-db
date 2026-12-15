<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    protected $fillable = ['code', 'name', 'building'];

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }
}

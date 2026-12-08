<?php

namespace App\Models;

use Database\Factories\PlantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code',
    'name',
    'is_active',
])]
class Plant extends Model
{
    /** @use HasFactory<PlantFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(Line::class);
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    public function inspectionSessions(): HasMany
    {
        return $this->hasMany(InspectionSession::class);
    }
}

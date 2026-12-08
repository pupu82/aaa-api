<?php

namespace App\Actions\MasterData;

use App\Models\Line;

class CreateLine
{
    /**
     * @param  array{plant_id: int, code: string, name: string, is_active?: bool}  $attributes
     */
    public function handle(array $attributes): Line
    {
        $attributes['is_active'] ??= true;

        return Line::create($attributes);
    }
}

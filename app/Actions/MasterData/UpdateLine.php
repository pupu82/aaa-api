<?php

namespace App\Actions\MasterData;

use App\Models\Line;

class UpdateLine
{
    /**
     * @param  array{plant_id?: int, code?: string, name?: string, is_active?: bool}  $attributes
     */
    public function handle(Line $line, array $attributes): Line
    {
        $line->update($attributes);

        return $line;
    }
}

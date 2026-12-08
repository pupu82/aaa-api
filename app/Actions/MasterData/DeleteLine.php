<?php

namespace App\Actions\MasterData;

use App\Models\Line;

class DeleteLine
{
    public function handle(Line $line): void
    {
        $line->delete();
    }
}

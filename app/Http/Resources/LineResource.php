<?php

namespace App\Http\Resources;

use App\Models\Line;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Line */
class LineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'plant_id' => $this->plant_id,
            'code' => $this->code,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'plant' => new PlantResource($this->whenLoaded('plant')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

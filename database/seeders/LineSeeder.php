<?php

namespace Database\Seeders;

use App\Models\Line;
use App\Models\Plant;
use Illuminate\Database\Seeder;

class LineSeeder extends Seeder
{
    /**
     * Seed the initial production lines. A prefix names the production process
     * (UCP, STT, IP, RB, PU, STF, ASS), never a plant; every line belongs to an
     * existing plant such as PLANT-A or UCP.
     */
    public function run(): void
    {
        $lines = [
            'UCP' => $this->numberedLines('UCP', 1, 4),
            'PLANT-A' => [
                ...$this->numberedLines('STT', 1, 5),
                'IP-A',
                'RB-A',
                'PU-A',
                ...$this->plantGridLines('STF', 'A'),
                ...$this->plantGridLines('ASS', 'A'),
            ],
            'PLANT-B' => [
                'IP-B',
                'RB-B',
                'PU-B',
                ...$this->plantGridLines('STF', 'B'),
                ...$this->plantGridLines('ASS', 'B'),
            ],
            'PLANT-C' => [
                'IP-C',
                'RB-C',
                'PU-C',
                ...$this->plantGridLines('STF', 'C'),
                ...$this->plantGridLines('ASS', 'C'),
            ],
            'PLANT-D' => [
                ...$this->plantGridLines('STF', 'D'),
                ...$this->plantGridLines('ASS', 'D'),
            ],
            'PLANT-E' => [
                ...$this->plantGridLines('STF', 'E'),
                ...$this->plantGridLines('ASS', 'E'),
            ],
            'PLANT-F' => [
                ...$this->plantGridLines('STF', 'F'),
                ...$this->plantGridLines('ASS', 'F'),
            ],
            'PLANT-G' => [
                ...$this->plantGridLines('STF', 'G'),
                ...$this->plantGridLines('ASS', 'G'),
            ],
        ];

        foreach ($lines as $plantCode => $codes) {
            $plant = Plant::query()->where('code', $plantCode)->first();

            if ($plant === null) {
                continue;
            }

            foreach ($codes as $code) {
                Line::firstOrCreate(
                    ['plant_id' => $plant->id, 'code' => $code],
                    ['name' => $code],
                );
            }
        }
    }

    /**
     * @return list<string>
     */
    private function numberedLines(string $prefix, int $from, int $to): array
    {
        return array_map(
            fn (int $number): string => $prefix.'-'.$number,
            range($from, $to),
        );
    }

    /**
     * @return list<string>
     */
    private function plantGridLines(string $prefix, string $plantLetter): array
    {
        return array_map(
            fn (int $number): string => $prefix.'-'.$plantLetter.$number,
            range(1, 5),
        );
    }
}

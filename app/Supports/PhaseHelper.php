<?php

namespace App\Support;

use InvalidArgumentException;

class PhaseHelper
{
    public static function fromLevel(int|string $level): string
    {
        return match ((int) $level) {
            1, 2 => 'A',
            3, 4 => 'B',
            5, 6 => 'C',
            default => throw new InvalidArgumentException("Level kelas tidak valid: {$level}"),
        };
    }

    public static function levelsForPhase(string $phase): array
    {
        return match (strtoupper($phase)) {
            'A' => [1, 2],
            'B' => [3, 4],
            'C' => [5, 6],
            default => [],
        };
    }

    public static function label(string $phase): string
    {
        return match (strtoupper($phase)) {
            'A' => 'Fase A (Kelas 1–2)',
            'B' => 'Fase B (Kelas 3–4)',
            'C' => 'Fase C (Kelas 5–6)',
            default => strtoupper($phase),
        };
    }
}
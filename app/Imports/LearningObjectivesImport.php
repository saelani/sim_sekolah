<?php

namespace App\Imports;

use App\Models\LearningObjective;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Maatwebsite\Excel\Concerns\ToCollection;

class LearningObjectivesImport implements ToCollection
{
    protected int $subjectId;
    protected int $sumativeScopeId;
    protected string $phase;
    protected int $level;
    protected int $semester;

    public function __construct(
        int $subjectId,
        int $sumativeScopeId,
        string $phase,
        int $level,
        int $semester
    ) {
        $this->subjectId       = $subjectId;
        $this->sumativeScopeId = $sumativeScopeId;
        $this->level           = $level;
        $this->phase           = static::resolvePhaseFromLevel($level, $phase);
        $this->semester        = $semester;
    }

    public function collection(Collection $rows): void
    {
        $nextNumber = $this->nextCodeNumber();

        foreach ($rows as $index => $row) {
            $rawArray = is_array($row) ? $row : $row->toArray();

            $cells = array_values(array_filter(
                $rawArray,
                fn ($val): bool => ! is_null($val) && trim((string) $val) !== ''
            ));

            if (empty($cells)) {
                continue;
            }

            $fullSentence = implode(', ', array_map(fn ($val): string => trim((string) $val), $cells));
            $description = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $fullSentence));

            if ($description === '') {
                continue;
            }

            $lowerText = strtolower($description);
            if ($index === 0 && (
                str_contains($lowerText, 'description') ||
                str_contains($lowerText, 'deskripsi') ||
                str_contains($lowerText, 'tujuan pembelajaran')
            )) {
                continue;
            }

            Log::info("HASIL PEMBACAAN UTUH ROW {$index}: " . $description);

            $tp = new LearningObjective();
            $tp->subject_id        = $this->subjectId;
            $tp->sumative_scope_id = $this->sumativeScopeId;
            $tp->phase             = $this->phase;
            $tp->level             = $this->level;
            $tp->semester          = $this->semester;
            $tp->description       = $description;

            if (empty($tp->code)) {
                $tp->code = 'TP-' . $nextNumber;
                $nextNumber++;
            }

            $tp->save();
        }
    }

    protected function nextCodeNumber(): int
    {
        $count = LearningObjective::query()
            ->where('subject_id', $this->subjectId)
            ->where('sumative_scope_id', $this->sumativeScopeId)
            ->where('level', $this->level)
            ->where('semester', $this->semester)
            ->count();

        return $count + 1;
    }

    protected static function resolvePhaseFromLevel(int $level, string $fallbackPhase = ''): string
    {
        if (class_exists(\App\Support\PhaseHelper::class)) {
            return \App\Support\PhaseHelper::fromLevel($level);
        }

        if (class_exists(\App\Supports\PhaseHelper::class)) {
            return \App\Supports\PhaseHelper::fromLevel($level);
        }

        return match ($level) {
            1, 2 => 'A',
            3, 4 => 'B',
            5, 6 => 'C',
            default => in_array(strtoupper(trim($fallbackPhase)), ['A', 'B', 'C'], true)
                ? strtoupper(trim($fallbackPhase))
                : throw new InvalidArgumentException("Level kelas tidak valid: {$level}"),
        };
    }
}
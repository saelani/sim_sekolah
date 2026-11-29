<?php

namespace App\Exports;

use App\Models\LearningObjective;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class LearningObjectivesExport implements FromQuery, WithHeadings, WithMapping
{
    public function query(): Builder
    {
        $query = $this->baseQuery()->with(['subject', 'sumativeScope']);

        $user = Auth::user();
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
            return $query;
        }

        $teacherId = Teacher::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->value('id');

        if (! $teacherId) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($teacherId): void {
            $q->where('teacher_id', $teacherId)
                ->orWhereHas('subject.teacherSubjectClasses', function (Builder $tsc) use ($teacherId): void {
                    $tsc->where('teacher_id', $teacherId);
                });
        });
    }

    public function headings(): array
    {
        return [
            'Mata Pelajaran',
            'Bab / Lingkup Materi',
            'Fase',
            'Kelas',
            'Semester',
            'Kode TP',
            'Deskripsi TP',
        ];
    }

    public function map($row): array
    {
        $level = $row->level !== null ? (int) $row->level : null;
        $phase = $this->resolvePhase($row->phase ?? null, $level);

        return [
            $row->subject?->name ?? '-',
            $row->sumativeScope?->name ?? '-',
            $phase ?? '-',
            $level ?? '-',
            $row->semester ?? '-',
            $row->code ?? '-',
            $row->description ?? '',
        ];
    }

    protected function baseQuery(): Builder
    {
        $akademikResource = 'App\\Filament\\Admin\\Resources\\Akademik\\LearningObjectiveResource';
        if (class_exists($akademikResource) && method_exists($akademikResource, 'getEloquentQuery')) {
            return $akademikResource::getEloquentQuery();
        }

        $legacyResource = 'App\\Filament\\Resources\\LearningObjectiveResource';
        if (class_exists($legacyResource) && method_exists($legacyResource, 'getEloquentQuery')) {
            return $legacyResource::getEloquentQuery();
        }

        return LearningObjective::query();
    }

    protected function resolvePhase(?string $phase, ?int $level): ?string
    {
        if ($level !== null) {
            return match ($level) {
                1, 2 => 'A',
                3, 4 => 'B',
                5, 6 => 'C',
                default => filled($phase) ? strtoupper((string) $phase) : null,
            };
        }

        return filled($phase) ? strtoupper((string) $phase) : null;
    }
}
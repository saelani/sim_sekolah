<?php

namespace App\Support;

use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class SubjectAccessHelper
{
    public static function currentTeacherId(): ?int
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        return Teacher::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->value('id');
    }

    public static function applyTaughtSubjects(
        Builder $query,
        ?int $classId = null,
        ?string $phase = null,
        ?int $academicYearId = null
    ): Builder {
        $teacherId = static::currentTeacherId();

        // Jika user belum login atau bukan guru aktif yang terdaftar di acad_teachers, kembalikan kosong
        if (! $teacherId) {
            return $query->whereRaw('1 = 0');
        }

        $query->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($teacherId, $classId, $academicYearId): void {
            $tsc->where('teacher_id', $teacherId);

            if (! empty($classId)) {
                $tsc->where('class_id', $classId);
            }

            if (! empty($academicYearId)) {
                $tsc->where('academic_year_id', $academicYearId);
            }
        });

        if (! empty($phase)) {
            $phaseUpper = strtoupper($phase);
            $levels = match ($phaseUpper) {
                'A' => [1, 2],
                'B' => [3, 4],
                'C' => [5, 6],
                default => [],
            };

            $query->whereHas('teacherSubjectClasses.schoolClass', function (Builder $classQuery) use ($phaseUpper, $levels): void {
                if (! empty($levels)) {
                    $classQuery->where(function (Builder $q) use ($phaseUpper, $levels): void {
                        $q->whereIn('level', $levels)
                            ->orWhere('phase', $phaseUpper);
                    });
                } else {
                    $classQuery->where('phase', $phaseUpper);
                }
            });
        }

        return $query->orderBy('order_number')->orderBy('name');
    }
}
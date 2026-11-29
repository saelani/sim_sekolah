<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TeacherSubjectClass extends Model
{
    /**
     * The table associated with the model.
     */
    protected $table = 'acad_teacher_subject_classes';

    public $timestamps = true;

    protected $fillable = [
        'teacher_id',
        'subject_id',
        'class_id',
        'academic_year_id',
    ];

    public function teacher()
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    /**
     * Helper fase dari relasi kelas (1-2 => A, 3-4 => B, 5-6 => C).
     */
    public function getPhaseAttribute(): ?string
    {
        $level = $this->schoolClass?->level;

        if (! $level) {
            return $this->schoolClass?->phase;
        }

        return match ((int) $level) {
            1, 2 => 'A',
            3, 4 => 'B',
            5, 6 => 'C',
            default => $this->schoolClass?->phase,
        };
    }

    /**
     * Filter penugasan mapel berdasarkan user login (via acad_teachers.user_id).
     */
    public function scopeForUser(
        Builder $query,
        int $userId,
        ?int $classId = null,
        ?int $academicYearId = null,
        ?string $phase = null
    ): Builder {
        return $query
            ->whereHas('teacher', function (Builder $teacherQuery) use ($userId) {
                $teacherQuery->where('user_id', $userId)
                    ->where('is_active', true);
            })
            ->when($classId, fn (Builder $q) => $q->where('class_id', $classId))
            ->when($academicYearId, fn (Builder $q) => $q->where('academic_year_id', $academicYearId))
            ->when($phase, function (Builder $q) use ($phase) {
                $phaseUpper = strtoupper($phase);
                $levels = match ($phaseUpper) {
                    'A' => [1, 2],
                    'B' => [3, 4],
                    'C' => [5, 6],
                    default => [],
                };

                $q->whereHas('schoolClass', function (Builder $classQuery) use ($phaseUpper, $levels) {
                    if (! empty($levels)) {
                        $classQuery->whereIn('level', $levels)
                            ->orWhere('phase', $phaseUpper);
                    } else {
                        $classQuery->where('phase', $phaseUpper);
                    }
                });
            });
    }
}
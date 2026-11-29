<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    /**
     * The table associated with the model.
     */
    protected $table = 'acad_subjects';

    public $timestamps = true;

    protected $fillable = [
        'schedule_id',
        'school_id',
        'assignment_id',
        'learning_objective_id',
        'code',
        'name',
        'category',
        'order_number',
    ];

    public function schedule()
    {
        return $this->hasMany(Schedule::class, 'subject_id', 'id');
    }

    public function assignment()
    {
        return $this->hasMany(Assignment::class, 'subject_id', 'id');
    }

    public function learningObjective()
    {
        return $this->hasMany(LearningObjective::class, 'subject_id', 'id');
    }

    public function p5Project()
    {
        return $this->hasMany(P5Project::class, 'subject_id', 'id');
    }

    public function exam()
    {
        return $this->hasMany(Exam::class, 'subject_id', 'id');
    }

    public function material()
    {
        return $this->hasMany(Material::class, 'subject_id', 'id');
    }

    public function teacherSubjectClasses()
    {
        return $this->hasMany(TeacherSubjectClass::class, 'subject_id', 'id');
    }

    /**
     * Filter mata pelajaran berdasarkan user yang mengampu (via acad_teachers & acad_teacher_subject_classes).
     */
    public function scopeTaughtByUser(
        Builder $query,
        int $userId,
        ?int $classId = null,
        ?int $academicYearId = null
    ): Builder {
        return $query->whereHas('teacherSubjectClasses', function (Builder $q) use ($userId, $classId, $academicYearId) {
            $q->whereHas('teacher', function (Builder $teacherQuery) use ($userId) {
                $teacherQuery->where('user_id', $userId)
                    ->where('is_active', true);
            });

            if (! empty($classId)) {
                $q->where('class_id', $classId);
            }

            if (! empty($academicYearId)) {
                $q->where('academic_year_id', $academicYearId);
            }
        })->orderBy('order_number')->orderBy('name');
    }

    /**
     * Helper praktis: jika admin/headmaster tampilkan semua mapel, jika guru tampilkan mapel yang diampu.
     */
    public function scopeForCurrentUser(
        Builder $query,
        ?object $user,
        ?int $classId = null,
        ?int $academicYearId = null
    ): Builder {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
            return $query->orderBy('order_number')->orderBy('name');
        }

        return $query->taughtByUser(
            userId: (int) $user->id,
            classId: $classId,
            academicYearId: $academicYearId
        );
    }
}
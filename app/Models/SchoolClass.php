<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class SchoolClass extends Model
{
    /**
     * The table associated with the model.
     */
    protected $table = 'acad_classes';

    public $timestamps = true;

    protected $fillable = [
        'academic_year_id',
        'student_id',
        'name',
        'phase',
        'level',
        'teacher_id',
    ];

    protected static function booted(): void
    {
        static::saving(function (SchoolClass $schoolClass): void {
            if (filled($schoolClass->level)) {
                $schoolClass->phase = static::resolvePhaseFromLevel((int) $schoolClass->level);
            }
        });
    }

    public static function resolvePhaseFromLevel(int $level): string
    {
        return match ($level) {
            1, 2 => 'A',
            3, 4 => 'B',
            5, 6 => 'C',
            default => throw new InvalidArgumentException("Level kelas tidak valid: {$level}"),
        };
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function students()
    {
        return $this->hasMany(Student::class, 'class_id');
    }

    // Alias agar pemanggilan lama ->student() tetap aman
    public function student()
    {
        return $this->students();
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class, 'class_id');
    }

    public function homeroomTeacher()
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function teacherSubjectClasses()
    {
        return $this->hasMany(TeacherSubjectClass::class, 'class_id');
    }
}
<?php

namespace App\Policies;

use App\Models\AcademicCalendar;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AcademicCalendarPolicy
{
    protected function isAdminOrHeadmaster(User $user, ?int $teacherId = null): bool
    {
        if ((bool) ($user->is_admin ?? false)) {
            return true;
        }

        $userRole = strtolower((string) ($user->role ?? $user->role_type ?? ''));
        if (in_array($userRole, ['admin', 'headmaster', 'super_admin'], true)) {
            return true;
        }

        if ($teacherId) {
            $teacherRole = strtolower((string) (Teacher::whereKey($teacherId)->value('role_type') ?? ''));
            if (in_array($teacherRole, ['admin', 'headmaster', 'super_admin'], true)) {
                return true;
            }
        }

        return false;
    }

    protected function resolveTeacherId(User $user): ?int
    {
        if (method_exists($user, 'resolveTeacher')) {
            $resolved = $user->resolveTeacher();
            if ($resolved?->id) {
                return (int) $resolved->id;
            }
        }

        if (! empty($user->teacher_id)) {
            return (int) $user->teacher_id;
        }

        $byUserId = Teacher::where('user_id', $user->id)->value('id')
            ?? DB::table('acad_teachers')->where('user_id', $user->id)->value('id');

        return $byUserId ? (int) $byUserId : null;
    }

    protected function ownsCalendar(User $user, AcademicCalendar $academicCalendar): bool
    {
        $teacherId = $this->resolveTeacherId($user);

        if ($this->isAdminOrHeadmaster($user, $teacherId)) {
            return true;
        }

        if (isset($academicCalendar->user_id) && (int) $academicCalendar->user_id === (int) $user->id) {
            return true;
        }

        if ($teacherId) {
            if (isset($academicCalendar->teacher_id) && (int) $academicCalendar->teacher_id === $teacherId) {
                return true;
            }

            $lo = $academicCalendar->learningObjective;
            if ($lo) {
                if ((int) $lo->teacher_id === $teacherId) {
                    return true;
                }

                if ((int) optional($lo->sumativeScope)->teacher_id === $teacherId) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return true; // Semua user login bisa melihat daftar (nanti difilter di Resource)
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, AcademicCalendar $academicCalendar): bool
    {
        return $this->ownsCalendar($user, $academicCalendar);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return true; // Semua user yang login boleh membuat data baru
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, AcademicCalendar $academicCalendar): bool
    {
        return $this->ownsCalendar($user, $academicCalendar);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, AcademicCalendar $academicCalendar): bool
    {
        return $this->ownsCalendar($user, $academicCalendar);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, AcademicCalendar $academicCalendar): bool
    {
        $teacherId = $this->resolveTeacherId($user);

        return $this->isAdminOrHeadmaster($user, $teacherId);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, AcademicCalendar $academicCalendar): bool
    {
        $teacherId = $this->resolveTeacherId($user);

        return $this->isAdminOrHeadmaster($user, $teacherId);
    }
}
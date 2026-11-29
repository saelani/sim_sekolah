<?php

namespace App\Http\Controllers\Pdf\Concerns;

use App\Models\Teacher;
use Illuminate\Support\Facades\DB;

trait AuthorizesAcademicPdf
{
    protected function resolveTeacher($user): ?Teacher
    {
        if (! $user) {
            return null;
        }

        if (method_exists($user, 'resolveTeacher')) {
            $resolved = $user->resolveTeacher();
            if ($resolved instanceof Teacher) {
                return $resolved;
            }
        }

        $teacher = $user->teacher ?? null;
        if ($teacher instanceof \Illuminate\Support\Collection) {
            $teacher = $teacher->first();
        }
        if ($teacher instanceof Teacher) {
            return $teacher;
        }

        if (! empty($user->teacher_id)) {
            $byId = Teacher::find($user->teacher_id);
            if ($byId) {
                return $byId;
            }
        }

        return Teacher::where('user_id', $user->id)->first();
    }

    protected function resolveTeacherId($user, ?Teacher $teacher = null): ?int
    {
        if ($teacher?->id) {
            return (int) $teacher->id;
        }

        if (! $user) {
            return null;
        }

        if (! empty($user->teacher_id)) {
            return (int) $user->teacher_id;
        }

        $byUserId = Teacher::where('user_id', $user->id)->value('id')
            ?? DB::table('acad_teachers')->where('user_id', $user->id)->value('id');

        return $byUserId ? (int) $byUserId : null;
    }

    protected function isAdminOrHeadmaster($user, ?Teacher $teacher = null, ?int $teacherId = null): bool
    {
        if (! $user) {
            return false;
        }

        if ((bool) ($user->is_admin ?? false)) {
            return true;
        }

        $userRole = strtolower((string) ($user->role ?? $user->role_type ?? ''));
        if (in_array($userRole, ['admin', 'headmaster', 'super_admin'], true)) {
            return true;
        }

        if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'headmaster', 'super_admin'])) {
            return true;
        }

        $teacherRole = strtolower((string) ($teacher?->role_type ?? $teacher?->role ?? ''));
        if (in_array($teacherRole, ['admin', 'headmaster', 'super_admin'], true)) {
            return true;
        }

        if ($teacherId) {
            $dbRole = strtolower((string) (Teacher::whereKey($teacherId)->value('role_type') ?? ''));
            if (in_array($dbRole, ['admin', 'headmaster', 'super_admin'], true)) {
                return true;
            }
        }

        return false;
    }

    protected function authorizeAcademicPdf($user, ?Teacher $teacher, ?int $teacherId): bool
    {
        if (! $user) {
            return false;
        }

        if ($this->isAdminOrHeadmaster($user, $teacher, $teacherId)) {
            return true;
        }

        $role = strtolower((string) ($user->role ?? $user->role_type ?? ''));
        if ($teacher || $teacherId || in_array($role, ['teacher', 'guru', 'staff', 'operator'], true)) {
            return true;
        }

        return false;
    }
}
<?php

namespace App\Filament\Admin\Resources\StudentSavings;

use App\Filament\Admin\Resources\StudentSavings\Pages\BulkStudentSaving;
use App\Filament\Admin\Resources\StudentSavings\Pages\CreateStudentSaving;
use App\Filament\Admin\Resources\StudentSavings\Pages\EditStudentSaving;
use App\Filament\Admin\Resources\StudentSavings\Pages\ListStudentSavings;
use App\Filament\Admin\Resources\StudentSavings\Schemas\StudentSavingForm;
use App\Filament\Admin\Resources\StudentSavings\Tables\StudentSavingsTable;
use App\Models\StudentSavings;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class StudentSavingResource extends Resource
{
    protected static ?string $model = StudentSavings::class;

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-wallet';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Operasional';
    }

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return 'Tabungan Siswa';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Tabungan Siswa';
    }

    protected static function isAdminOrHeadmaster(?object $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user) {
            return false;
        }

        $role = strtolower(trim((string) ($user->role ?? $user->type ?? '')));

        return in_array($role, ['admin', 'administrator', 'super_admin', 'headmaster', 'kepala_sekolah', 'kepsek'], true);
    }

    protected static function resolveTeacherId(?object $user = null): ?int
    {
        $user ??= Auth::user();

        if (! $user) {
            return null;
        }

        if (! empty($user->teacher_id)) {
            return (int) $user->teacher_id;
        }

        if (method_exists($user, 'resolveTeacher')) {
            $teacher = $user->resolveTeacher();
            if ($teacher?->id !== null) {
                return (int) $teacher->id;
            }
        }

        $teacherId = $user->teacher?->id ?? $user->teacherByUserId?->id ?? null;
        if ($teacherId !== null) {
            return (int) $teacherId;
        }

        $teacher = DB::table('acad_teachers')->where('user_id', $user->id)->first();

        return $teacher?->id !== null ? (int) $teacher->id : null;
    }

    protected static function isHomeroomTeacher(?object $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user) {
            return false;
        }

        $role = strtolower(trim((string) ($user->role ?? $user->type ?? '')));
        if (in_array($role, ['homeroom_teacher', 'wali_kelas', 'guru_kelas', 'class_teacher'], true)) {
            return true;
        }

        $teacherId = static::resolveTeacherId($user);
        if (! $teacherId) {
            return false;
        }

        if (DbSchema::hasTable('acad_teachers')) {
            $teacher = DB::table('acad_teachers')->where('id', $teacherId)->first();
            if ($teacher) {
                $teacherRole = strtolower(trim((string) ($teacher->role_type ?? $teacher->type ?? $teacher->jabatan ?? '')));
                if (
                    str_contains($teacherRole, 'guru kelas') ||
                    str_contains($teacherRole, 'wali kelas') ||
                    str_contains($teacherRole, 'homeroom') ||
                    ! empty($teacher->is_homeroom) ||
                    ! empty($teacher->is_wali_kelas)
                ) {
                    return true;
                }
            }
        }

        if (DbSchema::hasTable('acad_classes')) {
            $columns = DbSchema::getColumnListing('acad_classes');
            foreach (['homeroom_teacher_id', 'wali_kelas_id', 'teacher_id', 'guru_id'] as $col) {
                if (in_array($col, $columns, true) && DB::table('acad_classes')->where($col, $teacherId)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    protected static function canAccessPage(?object $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user) {
            return false;
        }

        return static::isAdminOrHeadmaster($user) || static::isHomeroomTeacher($user);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccessPage();
    }

    public static function canViewAny(): bool
    {
        return static::canAccessPage();
    }

    public static function canCreate(): bool
    {
        return static::canAccessPage();
    }

    public static function canView(Model $record): bool
    {
        return static::ownsRecordOrPrivileged($record);
    }

    public static function canEdit(Model $record): bool
    {
        return static::ownsRecordOrPrivileged($record);
    }

    public static function canDelete(Model $record): bool
    {
        return static::ownsRecordOrPrivileged($record);
    }

    protected static function ownsRecordOrPrivileged(Model $record): bool
    {
        $user = Auth::user();

        if (! $user || ! static::canAccessPage($user)) {
            return false;
        }

        if (static::isAdminOrHeadmaster($user)) {
            return true;
        }

        $allowedClassIds = static::getTeacherAllowedClassIds($user);
        if (empty($allowedClassIds)) {
            return false;
        }

        $studentClassId = $record->student?->class_id;

        return $studentClassId !== null && in_array((int) $studentClassId, array_map('intval', $allowedClassIds), true);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        if (! $user || ! static::canAccessPage($user)) {
            return $query->whereRaw('1 = 0');
        }

        if (static::isAdminOrHeadmaster($user)) {
            return $query;
        }

        $allowedClassIds = static::getTeacherAllowedClassIds($user);

        if (empty($allowedClassIds)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('student', function (Builder $q) use ($allowedClassIds) {
            $q->whereIn('class_id', $allowedClassIds);
        });
    }

    private static function getTeacherAllowedClassIds(?object $user = null): array
    {
        $user ??= Auth::user();

        if (! $user) {
            return [];
        }

        $teacherId = static::resolveTeacherId($user);

        if (! $teacherId) {
            return [];
        }

        $homeroomClassIds = [];
        if (DbSchema::hasTable('acad_classes')) {
            $columns = DbSchema::getColumnListing('acad_classes');
            foreach (['homeroom_teacher_id', 'wali_kelas_id', 'teacher_id', 'guru_id'] as $col) {
                if (in_array($col, $columns, true)) {
                    $ids = DB::table('acad_classes')->where($col, $teacherId)->pluck('id')->toArray();
                    $homeroomClassIds = array_merge($homeroomClassIds, $ids);
                }
            }
        }

        $subjectClassIds = [];
        if (DbSchema::hasTable('acad_teacher_subject_classes')) {
            $subjectClassIds = DB::table('acad_teacher_subject_classes')
                ->where('teacher_id', $teacherId)
                ->pluck('class_id')
                ->toArray();
        }

        return array_values(array_unique(array_merge($homeroomClassIds, $subjectClassIds)));
    }

    public static function form(Schema $schema): Schema
    {
        return StudentSavingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StudentSavingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListStudentSavings::route('/'),
            'create' => CreateStudentSaving::route('/create'),
            'bulk'   => BulkStudentSaving::route('/bulk'),
            'edit'   => EditStudentSaving::route('/{record}/edit'),
        ];
    }
}
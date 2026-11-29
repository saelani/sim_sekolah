<?php

namespace App\Filament\Admin\Resources\Operasional;

use App\Filament\Admin\Resources\Operasional\Pages\BulkOpsStudentAttendance;
use App\Filament\Admin\Resources\Operasional\Pages\CreateOpsStudentAttendance;
use App\Filament\Admin\Resources\Operasional\Pages\EditOpsStudentAttendance;
use App\Filament\Admin\Resources\Operasional\Pages\ListOpsStudentAttendances;
use App\Filament\Admin\Resources\Operasional\Schemas\OpsStudentAttendanceForm;
use App\Filament\Admin\Resources\Operasional\Tables\OpsStudentAttendancesTable;
use App\Models\OpsStudentAttendance;
use App\Models\SchoolClass;
use App\Models\Teacher;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class OpsStudentAttendanceResource extends Resource
{
    protected static ?string $model = OpsStudentAttendance::class;

    protected static ?int $navigationSort = 2;

    public static function getNavigationGroup(): ?string
    {
        return 'Operasional';
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-clipboard-document-list';
    }

    public static function getModelLabel(): string
    {
        return 'Absensi Siswa';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Absensi Siswa';
    }

    public static function isPrivilegedUser(?object $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user) {
            return false;
        }

        $role = strtolower(trim((string) ($user->role ?? $user->role_type ?? $user->type ?? '')));

        return in_array($role, ['admin', 'administrator', 'super_admin', 'headmaster', 'kepala_sekolah', 'kepsek'], true)
            || (bool) ($user->is_admin ?? false);
    }

    public static function getCurrentTeacherId(?object $user = null): ?int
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

        $teacher = Teacher::where('user_id', $user->id)->first();
        if ($teacher) {
            return (int) $teacher->id;
        }

        if (DbSchema::hasTable('acad_teachers')) {
            $teacherId = DB::table('acad_teachers')->where('user_id', $user->id)->value('id');
            if ($teacherId) {
                return (int) $teacherId;
            }
        }

        return null;
    }

    protected static function getTeacherClassIds(?int $teacherId): array
    {
        if (! $teacherId) {
            return [];
        }

        $ids = collect();

        $schoolClassTable = (new SchoolClass())->getTable();
        if (DbSchema::hasTable($schoolClassTable)) {
            $columns = DbSchema::getColumnListing($schoolClassTable);
            foreach (['teacher_id', 'homeroom_teacher_id', 'wali_kelas_id', 'guru_id'] as $col) {
                if (in_array($col, $columns, true)) {
                    $ids = $ids->merge(SchoolClass::where($col, $teacherId)->pluck('id'));
                }
            }
        }

        if (DbSchema::hasTable('acad_classes')) {
            $columns = DbSchema::getColumnListing('acad_classes');
            foreach (['teacher_id', 'homeroom_teacher_id', 'wali_kelas_id', 'guru_id'] as $col) {
                if (in_array($col, $columns, true)) {
                    $ids = $ids->merge(DB::table('acad_classes')->where($col, $teacherId)->pluck('id'));
                }
            }
        }

        if (DbSchema::hasTable('acad_teacher_subject_classes')) {
            $ids = $ids->merge(
                DB::table('acad_teacher_subject_classes')
                    ->where('teacher_id', $teacherId)
                    ->pluck('class_id')
            );
        }

        return $ids->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    protected static function applyOwnershipScope(Builder $query, ?object $user = null): Builder
    {
        $user ??= Auth::user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (static::isPrivilegedUser($user)) {
            return $query;
        }

        $model = $query->getModel();
        $table = $model->getTable();
        $columns = DbSchema::hasTable($table) ? DbSchema::getColumnListing($table) : [];
        $teacherId = static::getCurrentTeacherId($user);
        $teacherClassIds = static::getTeacherClassIds($teacherId);

        $hasUserCol = in_array('user_id', $columns, true);
        $hasTeacherCol = in_array('teacher_id', $columns, true);
        $hasClassCol = in_array('class_id', $columns, true);

        if (! $hasUserCol && ! ($hasTeacherCol && $teacherId) && ! ($hasClassCol && ! empty($teacherClassIds))) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($model, $user, $teacherId, $teacherClassIds, $hasUserCol, $hasTeacherCol, $hasClassCol) {
            $added = false;

            if ($hasUserCol) {
                $q->where($model->qualifyColumn('user_id'), $user->getAuthIdentifier());
                $added = true;
            }

            if ($hasTeacherCol && $teacherId) {
                $method = $added ? 'orWhere' : 'where';
                $q->{$method}($model->qualifyColumn('teacher_id'), $teacherId);
                $added = true;
            }

            if ($hasClassCol && ! empty($teacherClassIds)) {
                $method = $added ? 'orWhereIn' : 'whereIn';
                $q->{$method}($model->qualifyColumn('class_id'), $teacherClassIds);
                $added = true;
            }

            if (! $added) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    public static function teacherHasAttendanceData(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if (static::isPrivilegedUser($user)) {
            return true;
        }

        return static::applyOwnershipScope(OpsStudentAttendance::query(), $user)->exists();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return (bool) Auth::user();
    }

    public static function canViewAny(): bool
    {
        return (bool) Auth::user();
    }

    public static function canCreate(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if (static::isPrivilegedUser($user)) {
            return true;
        }

        $teacherId = static::getCurrentTeacherId($user);
        $teacherClassIds = static::getTeacherClassIds($teacherId);

        return $teacherId !== null || ! empty($teacherClassIds) || static::teacherHasAttendanceData();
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

    public static function canDeleteAny(): bool
    {
        return static::isPrivilegedUser();
    }

    protected static function ownsRecordOrPrivileged(Model $record): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if (static::isPrivilegedUser($user)) {
            return true;
        }

        $table = $record->getTable();
        $columns = DbSchema::hasTable($table) ? DbSchema::getColumnListing($table) : [];
        $teacherId = static::getCurrentTeacherId($user);
        $teacherClassIds = static::getTeacherClassIds($teacherId);

        if (in_array('user_id', $columns, true) && (int) $record->getAttribute('user_id') === (int) $user->getAuthIdentifier()) {
            return true;
        }

        if (in_array('teacher_id', $columns, true) && $teacherId && (int) $record->getAttribute('teacher_id') === $teacherId) {
            return true;
        }

        if (in_array('class_id', $columns, true) && ! empty($teacherClassIds)) {
            $recordClassId = $record->getAttribute('class_id');
            if ($recordClassId !== null && in_array((int) $recordClassId, $teacherClassIds, true)) {
                return true;
            }
        }

        return false;
    }

    public static function getAccessibleClassIds(): array
    {
        $user = Auth::user();
        if (! $user) {
            return [];
        }

        if (static::isPrivilegedUser($user)) {
            return SchoolClass::orderBy('name')->pluck('id')->all();
        }

        $teacherId = static::getCurrentTeacherId($user);

        return static::getTeacherClassIds($teacherId);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return static::applyOwnershipScope($query, Auth::user());
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListOpsStudentAttendances::route('/'),
            'create' => CreateOpsStudentAttendance::route('/create'),
            'edit'   => EditOpsStudentAttendance::route('/{record}/edit'),
            'bulk'   => BulkOpsStudentAttendance::route('/bulk'),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return OpsStudentAttendanceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OpsStudentAttendancesTable::configure($table);
    }
}
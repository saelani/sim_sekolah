<?php

namespace App\Filament\Admin\Resources\Operasional;

use App\Filament\Admin\Resources\Operasional\Pages\CreateOpsCashFlow;
use App\Filament\Admin\Resources\Operasional\Pages\EditOpsCashFlow;
use App\Filament\Admin\Resources\Operasional\Pages\ListOpsCashFlows;
use App\Filament\Admin\Resources\Operasional\Schemas\OpsCashFlowForm;
use App\Filament\Admin\Resources\Operasional\Tables\OpsCashFlowsTable;
use App\Models\OpsCashFlow;
use App\Models\SchoolClass;
use App\Models\Teacher;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as DbSchema;

class OpsCashFlowResource extends Resource
{
    protected static ?string $model = OpsCashFlow::class;
    protected static ?int $navigationSort = 1;

    public static function getNavigationGroup(): ?string
    {
        return 'Operasional';
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-banknotes';
    }

    public static function getModelLabel(): string
    {
        return 'Arus Kas';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Arus Kas';
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListOpsCashFlows::route('/'),
            'create' => CreateOpsCashFlow::route('/create'),
            'edit'   => EditOpsCashFlow::route('/{record}/edit'),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return OpsCashFlowForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OpsCashFlowsTable::configure($table);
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

        $teacher = Teacher::find($teacherId);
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

        // Cek apakah guru terdaftar sebagai wali kelas / pengampu kelas di SchoolClass
        $classTable = (new SchoolClass())->getTable();
        if (DbSchema::hasTable($classTable)) {
            $columns = DbSchema::getColumnListing($classTable);
            foreach (['homeroom_teacher_id', 'wali_kelas_id', 'teacher_id', 'guru_id'] as $col) {
                if (in_array($col, $columns, true) && SchoolClass::where($col, $teacherId)->exists()) {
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

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        if (! $user || ! static::canAccessPage($user)) {
            return $query->whereRaw('1 = 0');
        }

        // Admin dan headmaster melihat semua data arus kas
        if (static::isAdminOrHeadmaster($user)) {
            return $query;
        }

        // Guru kelas hanya melihat data arus kas miliknya
        $model = $query->getModel();
        $table = $model->getTable();
        $schema = $model->getConnection()->getSchemaBuilder();
        $teacherId = static::resolveTeacherId($user);

        if ($teacherId && $schema->hasColumn($table, 'teacher_id')) {
            return $query->where($model->qualifyColumn('teacher_id'), $teacherId);
        }

        if ($schema->hasColumn($table, 'user_id')) {
            return $query->where($model->qualifyColumn('user_id'), $user->getAuthIdentifier());
        }

        if ($teacherId && method_exists($model, 'teacher')) {
            return $query->whereHas('teacher', function (Builder $q) use ($teacherId) {
                $q->where($q->getModel()->qualifyColumn('id'), $teacherId);
            });
        }

        return $query->whereRaw('1 = 0');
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

        $schema = $record->getConnection()->getSchemaBuilder();
        $table = $record->getTable();
        $teacherId = static::resolveTeacherId($user);

        if ($teacherId && $schema->hasColumn($table, 'teacher_id')) {
            return (int) $record->getAttribute('teacher_id') === $teacherId;
        }

        if ($schema->hasColumn($table, 'user_id')) {
            return (int) $record->getAttribute('user_id') === (int) $user->getAuthIdentifier();
        }

        if ($teacherId && method_exists($record, 'teacher') && $record->teacher) {
            return (int) $record->teacher->getKey() === $teacherId;
        }

        return false;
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

        $teacherByUserId = Teacher::where('user_id', $user->id)->first();

        return $teacherByUserId?->id !== null ? (int) $teacherByUserId->id : null;
    }

    public static function getRelations(): array
    {
        return [];
    }
}
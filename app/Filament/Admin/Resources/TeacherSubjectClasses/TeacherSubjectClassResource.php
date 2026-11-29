<?php

namespace App\Filament\Admin\Resources\TeacherSubjectClasses;

use App\Filament\Admin\Resources\TeacherSubjectClasses\Pages\CreateTeacherSubjectClass;
use App\Filament\Admin\Resources\TeacherSubjectClasses\Pages\EditTeacherSubjectClass;
use App\Filament\Admin\Resources\TeacherSubjectClasses\Pages\ListTeacherSubjectClasses;
use App\Filament\Admin\Resources\TeacherSubjectClasses\Schemas\TeacherSubjectClassForm;
use App\Filament\Admin\Resources\TeacherSubjectClasses\Tables\TeacherSubjectClassesTable;
use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class TeacherSubjectClassResource extends Resource
{
    protected static ?string $model = TeacherSubjectClass::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::AcademicCap;

    // 1. Mengubah Label Menu di Sidebar (Sub menu)
    protected static ?string $navigationLabel = 'Pembagian Guru';

    // (Opsional) Mengubah judul/label halaman secara keseluruhan (breadcrumb, title page, dll)
    protected static ?string $modelLabel = 'Pembagian Guru';
    protected static ?string $pluralModelLabel = 'Pembagian Guru';

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): ?string
    {
        return 'Pengelolaan Kelas';
    }

    protected static function isAdminOrHeadmaster(?object $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user) {
            return false;
        }

        $role = strtolower(trim((string) ($user->role ?? $user->role_type ?? $user->type ?? '')));

        return in_array($role, ['admin', 'administrator', 'super_admin', 'headmaster', 'kepala_sekolah', 'kepsek'], true)
            || (bool) ($user->is_admin ?? false);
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

        $teacher = Teacher::where('user_id', $user->id)->first();
        if ($teacher) {
            return (int) $teacher->id;
        }

        if (DbSchema::hasTable('acad_teachers')) {
            $acadTeacherId = DB::table('acad_teachers')->where('user_id', $user->id)->value('id');
            if ($acadTeacherId) {
                return (int) $acadTeacherId;
            }
        }

        return null;
    }

    protected static function canAccessResource(?object $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user) {
            return false;
        }

        if (static::isAdminOrHeadmaster($user)) {
            return true;
        }

        return static::resolveTeacherId($user) !== null;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccessResource();
    }

    public static function canViewAny(): bool
    {
        return static::canAccessResource();
    }

    public static function canCreate(): bool
    {
        return static::canAccessResource();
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
        return static::isAdminOrHeadmaster();
    }

    protected static function ownsRecordOrPrivileged(Model $record): bool
    {
        $user = Auth::user();

        if (! $user || ! static::canAccessResource($user)) {
            return false;
        }

        if (static::isAdminOrHeadmaster($user)) {
            return true;
        }

        $table = $record->getTable();
        $columns = DbSchema::hasTable($table) ? DbSchema::getColumnListing($table) : [];
        $teacherId = static::resolveTeacherId($user);

        if ($teacherId && in_array('teacher_id', $columns, true)) {
            return (int) $record->getAttribute('teacher_id') === $teacherId;
        }

        if ($teacherId && in_array('guru_id', $columns, true)) {
            return (int) $record->getAttribute('guru_id') === $teacherId;
        }

        if (in_array('user_id', $columns, true)) {
            return (int) $record->getAttribute('user_id') === (int) $user->getAuthIdentifier();
        }

        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        if (! $user || ! static::canAccessResource($user)) {
            return $query->whereRaw('1 = 0');
        }

        if (static::isAdminOrHeadmaster($user)) {
            return $query;
        }

        $model = $query->getModel();
        $table = $model->getTable();
        $columns = DbSchema::hasTable($table) ? DbSchema::getColumnListing($table) : [];
        $teacherId = static::resolveTeacherId($user);

        if ($teacherId && in_array('teacher_id', $columns, true)) {
            return $query->where($model->qualifyColumn('teacher_id'), $teacherId);
        }

        if ($teacherId && in_array('guru_id', $columns, true)) {
            return $query->where($model->qualifyColumn('guru_id'), $teacherId);
        }

        if (in_array('user_id', $columns, true)) {
            return $query->where($model->qualifyColumn('user_id'), $user->getAuthIdentifier());
        }

        return $query->whereRaw('1 = 0');
    }

    public static function form(Schema $schema): Schema
    {
        return TeacherSubjectClassForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TeacherSubjectClassesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTeacherSubjectClasses::route('/'),
            'create' => CreateTeacherSubjectClass::route('/create'),
            'edit' => EditTeacherSubjectClass::route('/{record}/edit'),
        ];
    }
}
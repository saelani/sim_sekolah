<?php

namespace App\Filament\Admin\Resources\Enrollments;

use App\Filament\Admin\Resources\Enrollments\Pages\CreateEnrollment;
use App\Filament\Admin\Resources\Enrollments\Pages\EditEnrollment;
use App\Filament\Admin\Resources\Enrollments\Pages\ListEnrollments;
use App\Filament\Admin\Resources\Enrollments\Schemas\EnrollmentForm;
use App\Filament\Admin\Resources\Enrollments\Tables\EnrollmentsTable;
use App\Models\Enrollment;
use App\Models\Teacher;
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

class EnrollmentResource extends Resource
{
    protected static ?string $model = Enrollment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::AcademicCap;

    // 1. Mengubah Label Menu di Sidebar (Sub menu)
    protected static ?string $navigationLabel = 'Pembagian Kelas';

    // (Opsional) Mengubah judul/label halaman secara keseluruhan (breadcrumb, title page, dll)
    protected static ?string $modelLabel = 'Pembagian Kelas';
    protected static ?string $pluralModelLabel = 'Pembagian Kelas';

    protected static ?int $navigationSort = 2;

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

    protected static function getTeacherClassIds(?int $teacherId): array
    {
        if (! $teacherId) {
            return [];
        }

        $ids = collect();
        $teacherCols = ['teacher_id', 'guru_id', 'homeroom_teacher_id', 'wali_kelas_id'];
        $classCols = ['class_id', 'school_class_id', 'kelas_id'];

        if (DbSchema::hasTable('acad_classes')) {
            $columns = DbSchema::getColumnListing('acad_classes');
            foreach ($teacherCols as $col) {
                if (in_array($col, $columns, true)) {
                    $ids = $ids->merge(DB::table('acad_classes')->where($col, $teacherId)->pluck('id'));
                }
            }
        }

        if (DbSchema::hasTable('acad_teacher_subject_classes')) {
            $columns = DbSchema::getColumnListing('acad_teacher_subject_classes');
            $matchedTeacherCol = collect($teacherCols)->first(fn ($col) => in_array($col, $columns, true));
            $matchedClassCol = collect($classCols)->first(fn ($col) => in_array($col, $columns, true));

            if ($matchedTeacherCol && $matchedClassCol) {
                $ids = $ids->merge(
                    DB::table('acad_teacher_subject_classes')
                        ->where($matchedTeacherCol, $teacherId)
                        ->pluck($matchedClassCol)
                );
            }
        }

        return $ids->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    public static function canViewAny(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        return static::isAdminOrHeadmaster($user) || static::resolveTeacherId($user) !== null;
    }

    public static function canCreate(): bool
    {
        return static::isAdminOrHeadmaster();
    }

    public static function canView(Model $record): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if (static::isAdminOrHeadmaster($user)) {
            return true;
        }

        $teacherClassIds = static::getTeacherClassIds(static::resolveTeacherId($user));
        $recordClassId = $record->getAttribute('class_id');

        return $recordClassId !== null && in_array((int) $recordClassId, $teacherClassIds, true);
    }

    public static function canEdit(Model $record): bool
    {
        return static::isAdminOrHeadmaster();
    }

    public static function canDelete(Model $record): bool
    {
        return static::isAdminOrHeadmaster();
    }

    public static function canDeleteAny(): bool
    {
        return static::isAdminOrHeadmaster();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (static::isAdminOrHeadmaster($user)) {
            return $query;
        }

        $teacherClassIds = static::getTeacherClassIds(static::resolveTeacherId($user));
        if (empty($teacherClassIds)) {
            return $query->whereRaw('1 = 0');
        }

        $model = $query->getModel();
        $table = $model->getTable();
        $columns = DbSchema::hasTable($table) ? DbSchema::getColumnListing($table) : [];

        if (in_array('class_id', $columns, true)) {
            return $query->whereIn($model->qualifyColumn('class_id'), $teacherClassIds);
        }

        return $query->whereRaw('1 = 0');
    }

    public static function form(Schema $schema): Schema
    {
        return EnrollmentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EnrollmentsTable::configure($table);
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
            'index' => ListEnrollments::route('/'),
            'create' => CreateEnrollment::route('/create'),
            'edit' => EditEnrollment::route('/{record}/edit'),
        ];
    }
}
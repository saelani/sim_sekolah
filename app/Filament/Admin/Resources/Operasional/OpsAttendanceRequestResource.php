<?php

namespace App\Filament\Admin\Resources\Operasional;

use App\Filament\Admin\Resources\Operasional\Pages\CreateOpsAttendanceRequest;
use App\Filament\Admin\Resources\Operasional\Pages\EditOpsAttendanceRequest;
use App\Filament\Admin\Resources\Operasional\Pages\ListOpsAttendanceRequests;
use App\Filament\Admin\Resources\Operasional\Schemas\OpsAttendanceRequestForm;
use App\Filament\Admin\Resources\Operasional\Tables\OpsAttendanceRequestsTable;
use App\Models\OpsAttendanceRequest;
use App\Models\Teacher;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class OpsAttendanceRequestResource extends Resource
{
    protected static ?string $model = OpsAttendanceRequest::class;
    protected static ?int $navigationSort = 0;

    public static function getNavigationGroup(): ?string
    {
        return 'Operasional';
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-document-text';
    }

    public static function getModelLabel(): string
    {
        return 'Request Absen';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Request Absen';
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListOpsAttendanceRequests::route('/'),
            'create' => CreateOpsAttendanceRequest::route('/create'),
            'edit'   => EditOpsAttendanceRequest::route('/{record}/edit'),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        if (method_exists(OpsAttendanceRequestForm::class, 'configure')) {
            return OpsAttendanceRequestForm::configure($schema);
        }

        if (method_exists(OpsAttendanceRequestForm::class, 'make')) {
            return OpsAttendanceRequestForm::make($schema);
        }

        if (method_exists(OpsAttendanceRequestForm::class, 'schema')) {
            return OpsAttendanceRequestForm::schema($schema);
        }

        return $schema;
    }

    public static function table(Table $table): Table
    {
        return OpsAttendanceRequestsTable::configure($table);
    }

    public static function isAdminOrHeadmaster(): bool
    {
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        $teacherRole = '';
        if (! empty($user->teacher_id)) {
            $teacher = Teacher::find($user->teacher_id);
            if ($teacher && ! empty($teacher->role_type)) {
                $teacherRole = strtolower(trim((string) $teacher->role_type));
            }
        }

        if (empty($teacherRole)) {
            $teacherByUserId = Teacher::where('user_id', $user->id)->first();
            if ($teacherByUserId && ! empty($teacherByUserId->role_type)) {
                $teacherRole = strtolower(trim((string) $teacherByUserId->role_type));
            }
        }

        $userRole = strtolower(trim((string) ($user->role ?? $user->type ?? '')));
        $fullRoleString = $userRole . ' ' . $teacherRole;

        return (
            str_contains($fullRoleString, 'headmaster') ||
            str_contains($fullRoleString, 'kepala') ||
            str_contains($fullRoleString, 'admin') ||
            str_contains($fullRoleString, 'super')
        );
    }

    protected static function resolveTeacherId(): ?int
    {
        $user = Auth::user();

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

        $teacherByUserId = Teacher::where('user_id', $user->id)->first();

        return $teacherByUserId?->id !== null ? (int) $teacherByUserId->id : null;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        $model = $query->getModel();
        $table = $model->getTable();
        $schema = $model->getConnection()->getSchemaBuilder();

        // Hanya tampilkan data yang benar-benar diajukan
        $query->where(function (Builder $q) use ($model, $table, $schema) {
            $hasCondition = false;

            if ($schema->hasColumn($table, 'submitted_at')) {
                $q->orWhereNotNull($model->qualifyColumn('submitted_at'));
                $hasCondition = true;
            }

            if ($schema->hasColumn($table, 'requested_at')) {
                $q->orWhereNotNull($model->qualifyColumn('requested_at'));
                $hasCondition = true;
            }

            if ($schema->hasColumn($table, 'status')) {
                $q->orWhere(function (Builder $sub) use ($model) {
                    $col = $model->qualifyColumn('status');
                    $sub->whereNotNull($col)
                        ->where($col, '!=', '')
                        ->where($col, '!=', 'draft');
                });
                $hasCondition = true;
            }

            if ($schema->hasColumn($table, 'reason')) {
                $q->orWhere(function (Builder $sub) use ($model) {
                    $col = $model->qualifyColumn('reason');
                    $sub->whereNotNull($col)
                        ->where($col, '!=', '');
                });
                $hasCondition = true;
            }

            if (! $hasCondition) {
                $q->whereRaw('1 = 1');
            }
        });

        if (static::isAdminOrHeadmaster()) {
            return $query;
        }

        $teacherId = static::resolveTeacherId();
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
        return (bool) Auth::user();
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

        if (! $user) {
            return false;
        }

        if (static::isAdminOrHeadmaster()) {
            return true;
        }

        $schema = $record->getConnection()->getSchemaBuilder();
        $table = $record->getTable();
        $teacherId = static::resolveTeacherId();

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

    public static function getRelations(): array
    {
        return [];
    }
}
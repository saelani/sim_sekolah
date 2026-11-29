<?php

namespace App\Filament\Admin\Resources\Akademik;

use App\Filament\Admin\Resources\Akademik\Pages\CreateLearningObjective;
use App\Filament\Admin\Resources\Akademik\Pages\EditLearningObjective;
use App\Filament\Admin\Resources\Akademik\Pages\ListLearningObjectives;
use App\Filament\Admin\Resources\Akademik\Schemas\LearningObjectiveForm;
use App\Filament\Admin\Resources\Akademik\Tables\LearningObjectiveTable;
use App\Models\LearningObjective;
use App\Models\Teacher;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class LearningObjectiveResource extends Resource
{
    protected static ?string $model = LearningObjective::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::LightBulb;

    // 1. Mengubah Label Menu di Sidebar (Sub menu)
    protected static ?string $navigationLabel = 'Capaian Pembelajaran';

    // Mengubah judul/label halaman secara keseluruhan (breadcrumb, title page, dll)
    protected static ?string $modelLabel = 'Capaian Pembelajaran';
    protected static ?string $pluralModelLabel = 'Capaian Pembelajaran';

    protected static ?int $navigationSort = 5;

    public static function getNavigationGroup(): ?string
    {
        return 'Akademik';
    }

    protected static function resolveTeacherId($user): ?int
    {
        if (! $user) {
            return null;
        }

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

    protected static function isAdminOrHeadmaster($user, ?int $teacherId = null): bool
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

        if ($teacherId) {
            $teacherRole = strtolower((string) (Teacher::whereKey($teacherId)->value('role_type') ?? ''));
            if (in_array($teacherRole, ['admin', 'headmaster', 'super_admin'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Membatasi data yang tampil di tabel berdasarkan user yang login.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        $teacherId = static::resolveTeacherId($user);

        if (static::isAdminOrHeadmaster($user, $teacherId)) {
            return $query;
        }

        $loModel = new LearningObjective();
        $loTable = $loModel->getTable();
        $hasLoTeacherCol = DbSchema::hasColumn($loTable, 'teacher_id');
        $hasLoUserCol    = DbSchema::hasColumn($loTable, 'user_id');

        return $query->where(function (Builder $q) use ($user, $teacherId, $loModel, $hasLoTeacherCol, $hasLoUserCol) {
            $matched = false;

            if ($hasLoUserCol) {
                $q->where('user_id', $user->id);
                $matched = true;
            }

            if ($teacherId) {
                if ($hasLoTeacherCol) {
                    $q->{$matched ? 'orWhere' : 'where'}('teacher_id', $teacherId);
                    $matched = true;
                }

                if (method_exists($loModel, 'sumativeScope')) {
                    $q->{$matched ? 'orWhereHas' : 'whereHas'}('sumativeScope', function (Builder $subQuery) use ($user, $teacherId) {
                        $scopeTable = $subQuery->getModel()->getTable();
                        $hasScopeTeacherCol = DbSchema::hasColumn($scopeTable, 'teacher_id');
                        $hasScopeUserCol    = DbSchema::hasColumn($scopeTable, 'user_id');

                        $subQuery->where(function (Builder $sq) use ($user, $teacherId, $hasScopeTeacherCol, $hasScopeUserCol) {
                            $innerMatched = false;

                            if ($hasScopeTeacherCol) {
                                $sq->where('teacher_id', $teacherId);
                                $innerMatched = true;
                            }

                            if ($hasScopeUserCol) {
                                $sq->{$innerMatched ? 'orWhere' : 'where'}('user_id', $user->id);
                                $innerMatched = true;
                            }

                            if (! $innerMatched) {
                                $sq->whereRaw('1 = 0');
                            }
                        });
                    });
                    $matched = true;
                }
            }

            if (! $matched) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    public static function form(Schema $schema): Schema
    {
        return LearningObjectiveForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LearningObjectiveTable::configure($table);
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
            'index'  => ListLearningObjectives::route('/'),
            'create' => CreateLearningObjective::route('/create'),
            'edit'   => EditLearningObjective::route('/{record}/edit'),
        ];
    }
}
<?php

namespace App\Filament\Admin\Resources\Akademik;

use App\Filament\Admin\Resources\Akademik\Pages\CreateSumativeScope;
use App\Filament\Admin\Resources\Akademik\Pages\EditSumativeScope;
use App\Filament\Admin\Resources\Akademik\Pages\ListSumativeScopes;
use App\Filament\Admin\Resources\Akademik\Schemas\SumativeScopeForm;
use App\Filament\Admin\Resources\Akademik\Tables\SumativeScopeTable;
use App\Models\SchoolClass;
use App\Models\SumativeScope;
use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class SumativeScopeResource extends Resource
{
    protected static ?string $model = SumativeScope::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Clipboard;

    protected static ?string $navigationLabel = 'Lingkup Materi';

    protected static ?string $modelLabel = 'Lingkup Materi';

    protected static ?string $pluralModelLabel = 'Lingkup Materi';

    protected static ?int $navigationSort = 3;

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

        $byUserId = Teacher::query()->where('user_id', $user->id)->value('id')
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
            $teacherRole = strtolower((string) (Teacher::query()->whereKey($teacherId)->value('role_type') ?? ''));
            if (in_array($teacherRole, ['admin', 'headmaster', 'super_admin'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Membatasi data yang tampil di tabel berdasarkan user/guru yang login.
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

        $model = new SumativeScope();
        $table = $model->getTable();
        $hasTeacherCol = DbSchema::hasColumn($table, 'teacher_id');
        $hasUserCol    = DbSchema::hasColumn($table, 'user_id');
        $hasSubjectCol = DbSchema::hasColumn($table, 'subject_id');
        $hasClassCol   = DbSchema::hasColumn($table, 'class_id') || DbSchema::hasColumn($table, 'class_room_id');
        $classColumn   = DbSchema::hasColumn($table, 'class_id') ? 'class_id' : 'class_room_id';

        $taughtAssignments = collect();
        $homeroomClassIds = collect();

        if ($teacherId) {
            $taughtAssignments = TeacherSubjectClass::query()
                ->where('teacher_id', $teacherId)
                ->get(['subject_id', 'class_id']);

            $homeroomClassIds = SchoolClass::query()
                ->where('teacher_id', $teacherId)
                ->pluck('id');
        }

        $taughtSubjectIds = $taughtAssignments->pluck('subject_id')->filter()->unique()->values();
        $taughtClassIds = $taughtAssignments->pluck('class_id')->filter()->unique()->values()
            ->merge($homeroomClassIds)->unique()->values();

        return $query->where(function (Builder $sub) use (
            $user,
            $teacherId,
            $hasTeacherCol,
            $hasUserCol,
            $hasSubjectCol,
            $hasClassCol,
            $classColumn,
            $taughtAssignments,
            $taughtSubjectIds,
            $taughtClassIds
        ): void {
            $matched = false;

            if ($hasTeacherCol && $teacherId) {
                $sub->where('teacher_id', $teacherId);
                $matched = true;
            }

            if ($hasUserCol) {
                $sub->{$matched ? 'orWhere' : 'where'}('user_id', $user->id);
                $matched = true;
            }

            if ($teacherId && $hasSubjectCol && $taughtSubjectIds->isNotEmpty()) {
                $sub->{$matched ? 'orWhere' : 'where'}(function (Builder $assignQuery) use (
                    $hasClassCol,
                    $classColumn,
                    $taughtAssignments,
                    $taughtSubjectIds,
                    $taughtClassIds
                ): void {
                    if ($hasClassCol && $taughtClassIds->isNotEmpty()) {
                        $assignQuery->where(function (Builder $pairQuery) use ($classColumn, $taughtAssignments, $taughtSubjectIds, $taughtClassIds): void {
                            $hasPair = false;

                            foreach ($taughtAssignments as $pair) {
                                if (! empty($pair->subject_id) && ! empty($pair->class_id)) {
                                    $pairQuery->{$hasPair ? 'orWhere' : 'where'}(function (Builder $pq) use ($classColumn, $pair): void {
                                        $pq->where('subject_id', (int) $pair->subject_id)
                                            ->where($classColumn, (int) $pair->class_id);
                                    });
                                    $hasPair = true;
                                }
                            }

                            $pairQuery->{$hasPair ? 'orWhere' : 'where'}(function (Builder $nullClassQuery) use ($classColumn, $taughtSubjectIds, $taughtClassIds): void {
                                $nullClassQuery->whereIn('subject_id', $taughtSubjectIds)
                                    ->where(function (Builder $cq) use ($classColumn, $taughtClassIds): void {
                                        $cq->whereNull($classColumn)
                                            ->orWhereIn($classColumn, $taughtClassIds);
                                    });
                            });
                        });
                    } else {
                        $assignQuery->whereIn('subject_id', $taughtSubjectIds);
                    }
                });
                $matched = true;
            }

            if (! $matched) {
                $sub->whereRaw('1 = 0');
            }
        });
    }

    public static function form(Schema $schema): Schema
    {
        return SumativeScopeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SumativeScopeTable::configure($table);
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
            'index'  => ListSumativeScopes::route('/'),
            'create' => CreateSumativeScope::route('/create'),
            'edit'   => EditSumativeScope::route('/{record}/edit'),
        ];
    }
}
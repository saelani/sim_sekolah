<?php

namespace App\Filament\Admin\Resources\Schedules;

use App\Filament\Admin\Resources\Schedules\Pages\CreateSchedule;
use App\Filament\Admin\Resources\Schedules\Pages\EditSchedule;
use App\Filament\Admin\Resources\Schedules\Pages\ListSchedules;
use App\Filament\Admin\Resources\Schedules\Schemas\ScheduleForm;
use App\Filament\Admin\Resources\Schedules\Tables\SchedulesTable;
use App\Models\Schedule;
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

class ScheduleResource extends Resource
{
    protected static ?string $model = Schedule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Calendar;

    protected static ?string $navigationLabel = 'Jadwal Pelajaran';

    protected static ?string $modelLabel = 'Jadwal Pelajaran';

    protected static ?string $pluralModelLabel = 'Jadwal Pelajaran';

    protected static ?int $navigationSort = 4;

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

        $scheduleModel = new Schedule();
        $scheduleTable = $scheduleModel->getTable();
        $hasScheduleTeacherCol = DbSchema::hasColumn($scheduleTable, 'teacher_id');
        $hasScheduleUserCol = DbSchema::hasColumn($scheduleTable, 'user_id');
        $hasScheduleClassCol = DbSchema::hasColumn($scheduleTable, 'class_id') || DbSchema::hasColumn($scheduleTable, 'class_room_id');
        $scheduleClassCol = DbSchema::hasColumn($scheduleTable, 'class_id') ? 'class_id' : 'class_room_id';
        $hasScheduleSubjectCol = DbSchema::hasColumn($scheduleTable, 'subject_id');

        $assignments = collect();
        if ($teacherId) {
            $assignments = TeacherSubjectClass::query()
                ->where('teacher_id', $teacherId)
                ->get(['subject_id', 'class_id']);
        }

        $taughtClassIds = $assignments->pluck('class_id')->filter()->unique()->values();
        $taughtSubjectIds = $assignments->pluck('subject_id')->filter()->unique()->values();

        return $query->where(function (Builder $sub) use (
            $user,
            $teacherId,
            $scheduleModel,
            $hasScheduleTeacherCol,
            $hasScheduleUserCol,
            $hasScheduleClassCol,
            $scheduleClassCol,
            $hasScheduleSubjectCol,
            $assignments,
            $taughtClassIds,
            $taughtSubjectIds
        ): void {
            $matched = false;

            if ($hasScheduleUserCol) {
                $sub->where('user_id', $user->id);
                $matched = true;
            }

            if ($teacherId) {
                if ($hasScheduleTeacherCol) {
                    $sub->{$matched ? 'orWhere' : 'where'}('teacher_id', $teacherId);
                    $matched = true;
                }

                if ($hasScheduleClassCol && $hasScheduleSubjectCol && $assignments->isNotEmpty()) {
                    $sub->{$matched ? 'orWhere' : 'where'}(function (Builder $pairQuery) use ($scheduleClassCol, $assignments): void {
                        $hasPair = false;
                        foreach ($assignments as $pair) {
                            if (! empty($pair->subject_id) && ! empty($pair->class_id)) {
                                $pairQuery->{$hasPair ? 'orWhere' : 'where'}(function (Builder $pq) use ($scheduleClassCol, $pair): void {
                                    $pq->where('subject_id', (int) $pair->subject_id)
                                        ->where($scheduleClassCol, (int) $pair->class_id);
                                });
                                $hasPair = true;
                            }
                        }
                        if (! $hasPair) {
                            $pairQuery->whereRaw('1 = 0');
                        }
                    });
                    $matched = true;
                } elseif ($hasScheduleClassCol && $taughtClassIds->isNotEmpty()) {
                    $sub->{$matched ? 'orWhereIn' : 'whereIn'}($scheduleClassCol, $taughtClassIds);
                    $matched = true;
                } elseif ($hasScheduleSubjectCol && $taughtSubjectIds->isNotEmpty()) {
                    $sub->{$matched ? 'orWhereIn' : 'whereIn'}('subject_id', $taughtSubjectIds);
                    $matched = true;
                }

                if (method_exists($scheduleModel, 'schoolClass')) {
                    $sub->{$matched ? 'orWhereHas' : 'whereHas'}('schoolClass', function (Builder $classQuery) use ($teacherId): void {
                        $classTable = $classQuery->getModel()->getTable();
                        $hasTeacherCol = DbSchema::hasColumn($classTable, 'teacher_id');
                        $hasHomeroomCol = DbSchema::hasColumn($classTable, 'homeroom_teacher_id');

                        $classQuery->where(function (Builder $cq) use ($teacherId, $hasTeacherCol, $hasHomeroomCol): void {
                            $innerMatched = false;

                            if ($hasTeacherCol) {
                                $cq->where('teacher_id', $teacherId);
                                $innerMatched = true;
                            }

                            if ($hasHomeroomCol) {
                                $cq->{$innerMatched ? 'orWhere' : 'where'}('homeroom_teacher_id', $teacherId);
                                $innerMatched = true;
                            }

                            if (! $innerMatched) {
                                $cq->whereRaw('1 = 0');
                            }
                        });
                    });
                    $matched = true;
                }

                if (method_exists($scheduleModel, 'subject')) {
                    $sub->{$matched ? 'orWhereHas' : 'whereHas'}('subject', function (Builder $subjectQuery) use ($teacherId): void {
                        $subjectTable = $subjectQuery->getModel()->getTable();
                        if (DbSchema::hasColumn($subjectTable, 'teacher_id')) {
                            $subjectQuery->where('teacher_id', $teacherId);
                        } elseif (method_exists($subjectQuery->getModel(), 'teacherSubjectClasses')) {
                            $subjectQuery->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($teacherId): void {
                                $tsc->where('teacher_id', $teacherId);
                            });
                        } else {
                            $subjectQuery->whereRaw('1 = 0');
                        }
                    });
                    $matched = true;
                }
            }

            if (! $matched) {
                $sub->whereRaw('1 = 0');
            }
        });
    }

    public static function form(Schema $schema): Schema
    {
        return ScheduleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SchedulesTable::configure($table);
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
            'index' => ListSchedules::route('/'),
            'create' => CreateSchedule::route('/create'),
            'edit' => EditSchedule::route('/{record}/edit'),
        ];
    }
}
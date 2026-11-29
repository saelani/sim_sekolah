<?php

namespace App\Filament\Admin\Resources\Schedules\Pages;

use App\Filament\Admin\Resources\Schedules\ScheduleResource;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Teacher;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class ListSchedules extends ListRecords
{
    protected static string $resource = ScheduleResource::class;

    protected function resolveTeacherId($user): ?int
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

    protected function isAdminOrHeadmaster($user, ?int $teacherId = null): bool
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

        if ($teacherId) {
            $teacherRole = strtolower((string) (Teacher::whereKey($teacherId)->value('role_type') ?? ''));
            if (in_array($teacherRole, ['admin', 'headmaster', 'super_admin'], true)) {
                return true;
            }
        }

        return false;
    }

    protected function getAvailableClassOptions(): array
    {
        $user = auth()->user();
        if (! $user) {
            return [];
        }

        $teacherId = $this->resolveTeacherId($user);

        if ($this->isAdminOrHeadmaster($user, $teacherId)) {
            return SchoolClass::orderBy('name')->pluck('name', 'id')->toArray();
        }

        $classModel = new SchoolClass();
        $classTable = $classModel->getTable();
        $hasTeacherCol  = DbSchema::hasColumn($classTable, 'teacher_id');
        $hasHomeroomCol = DbSchema::hasColumn($classTable, 'homeroom_teacher_id');

        $query = SchoolClass::query()->where(function (Builder $q) use ($user, $teacherId, $hasTeacherCol, $hasHomeroomCol) {
            $matched = false;

            if ($teacherId) {
                if ($hasTeacherCol) {
                    $q->where('teacher_id', $teacherId);
                    $matched = true;
                }

                if ($hasHomeroomCol) {
                    $q->{$matched ? 'orWhere' : 'where'}('homeroom_teacher_id', $teacherId);
                    $matched = true;
                }

                if (DbSchema::hasTable('acad_teacher_subject_classes')) {
                    $classIds = DB::table('acad_teacher_subject_classes')
                        ->where('teacher_id', $teacherId)
                        ->pluck('class_id')
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();

                    if (! empty($classIds)) {
                        $q->{$matched ? 'orWhereIn' : 'whereIn'}('id', $classIds);
                        $matched = true;
                    }
                }
            }

            // Fallback: kelas yang muncul pada jadwal milik user/guru ini
            $scheduleTable = (new Schedule())->getTable();
            if (DbSchema::hasColumn($scheduleTable, 'class_id')) {
                $schedClassIds = Schedule::query()
                    ->where(function (Builder $sq) use ($user, $teacherId, $scheduleTable) {
                        $sMatched = false;
                        if (DbSchema::hasColumn($scheduleTable, 'user_id')) {
                            $sq->where('user_id', $user->id);
                            $sMatched = true;
                        }
                        if ($teacherId && DbSchema::hasColumn($scheduleTable, 'teacher_id')) {
                            $sq->{$sMatched ? 'orWhere' : 'where'}('teacher_id', $teacherId);
                            $sMatched = true;
                        }
                        if (! $sMatched) {
                            $sq->whereRaw('1 = 0');
                        }
                    })
                    ->pluck('class_id')
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                if (! empty($schedClassIds)) {
                    $q->{$matched ? 'orWhereIn' : 'whereIn'}('id', $schedClassIds);
                    $matched = true;
                }
            }

            if (! $matched) {
                $q->whereRaw('1 = 0');
            }
        });

        $classes = $query->orderBy('name')->pluck('name', 'id')->toArray();

        // Jika masih kosong untuk guru yang punya data di ScheduleResource, ambil kelas dari jadwal yang tampil
        if (empty($classes)) {
            $fallbackClassIds = ScheduleResource::getEloquentQuery()
                ->pluck('class_id')
                ->filter()
                ->unique()
                ->values()
                ->all();

            if (! empty($fallbackClassIds)) {
                $classes = SchoolClass::whereIn('id', $fallbackClassIds)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->toArray();
            }
        }

        return $classes;
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),

            Action::make('downloadSchedulePdf')
                ->label('Cetak Jadwal PDF')
                ->icon('heroicon-o-printer')
                ->color('success')
                ->form([
                    Select::make('class_id')
                        ->label('Pilih Kelas')
                        ->options(fn (): array => $this->getAvailableClassOptions())
                        ->required()
                        ->searchable()
                        ->preload(),
                ])
                ->action(function (array $data): void {
                    $params = ['class_id' => $data['class_id'] ?? null];

                    if (\Illuminate\Support\Facades\Route::has('pdf.schedules')) {
                        $url = route('pdf.schedules', $params);
                    } elseif (\Illuminate\Support\Facades\Route::has('pdf.schedules.alias')) {
                        $url = route('pdf.schedules.alias', $params);
                    } else {
                        $url = url('/pdf/schedules?' . http_build_query($params));
                    }

                    $this->js("window.open('{$url}', '_blank');");
                }),
        ];
    }
}
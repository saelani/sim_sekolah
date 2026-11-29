<?php

namespace App\Http\Controllers\Pdf;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pdf\Concerns\AuthorizesAcademicPdf;
use App\Http\Traits\PdfPreviewable;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema as DbSchema;

class SchedulePdfController extends Controller
{
    use AuthorizesAcademicPdf;
    use PdfPreviewable;

    /**
     * @return array<int, string>
     */
    protected function defaultDaysOrder(): array
    {
        return ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    }

    /**
     * Susunan slot jam pelajaran (1 JP) & waktu istirahat yang dipakai di Blade.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function defaultMasterTimes(): array
    {
        return [
            ['type' => 'lesson', 'period' => 1, 'time' => '07:00 - 07:35'],
            ['type' => 'lesson', 'period' => 2, 'time' => '07:35 - 08:10'],
            ['type' => 'lesson', 'period' => 3, 'time' => '08:10 - 08:45'],
            ['type' => 'lesson', 'period' => 4, 'time' => '08:45 - 09:20'],
            ['type' => 'break',  'time' => '09:20 - 09:40', 'label' => 'Istirahat Pertama'],
            ['type' => 'lesson', 'period' => 5, 'time' => '09:40 - 10:15'],
            ['type' => 'lesson', 'period' => 6, 'time' => '10:15 - 10:50'],
            ['type' => 'lesson', 'period' => 7, 'time' => '10:50 - 11:25'],
            ['type' => 'break',  'time' => '11:25 - 11:45', 'label' => 'Istirahat Kedua'],
            ['type' => 'lesson', 'period' => 8, 'time' => '11:45 - 12:20'],
        ];
    }

    protected function resolvePhaseFromClass(?SchoolClass $schoolClass): ?string
    {
        if (! $schoolClass) {
            return null;
        }

        $level = (int) ($schoolClass->level ?? 0);

        return match ($level) {
            1, 2 => 'A',
            3, 4 => 'B',
            5, 6 => 'C',
            default => filled($schoolClass->phase) ? strtoupper((string) $schoolClass->phase) : null,
        };
    }

    protected function applyScheduleOwnershipFilter($query, $user, ?int $teacherId)
    {
        $model = new Schedule();
        $table = $model->getTable();
        $hasUserCol = DbSchema::hasColumn($table, 'user_id');
        $hasTeacherCol = DbSchema::hasColumn($table, 'teacher_id');
        $hasClassCol = DbSchema::hasColumn($table, 'class_id') || DbSchema::hasColumn($table, 'class_room_id');
        $classCol = DbSchema::hasColumn($table, 'class_id') ? 'class_id' : 'class_room_id';
        $hasSubjectCol = DbSchema::hasColumn($table, 'subject_id');

        $assignments = $teacherId
            ? TeacherSubjectClass::query()->where('teacher_id', $teacherId)->get(['subject_id', 'class_id'])
            : collect();

        return $query->where(function (Builder $q) use (
            $user,
            $teacherId,
            $model,
            $hasUserCol,
            $hasTeacherCol,
            $hasClassCol,
            $classCol,
            $hasSubjectCol,
            $assignments
        ): void {
            $matched = false;

            if ($hasUserCol) {
                $q->where('user_id', $user->id);
                $matched = true;
            }

            if ($teacherId) {
                if ($hasTeacherCol) {
                    $q->{$matched ? 'orWhere' : 'where'}('teacher_id', $teacherId);
                    $matched = true;
                }

                if ($hasClassCol && $hasSubjectCol && $assignments->isNotEmpty()) {
                    $q->{$matched ? 'orWhere' : 'where'}(function (Builder $pairQuery) use ($classCol, $assignments): void {
                        $hasPair = false;
                        foreach ($assignments as $pair) {
                            if (! empty($pair->subject_id) && ! empty($pair->class_id)) {
                                $pairQuery->{$hasPair ? 'orWhere' : 'where'}(function (Builder $pq) use ($classCol, $pair): void {
                                    $pq->where('subject_id', (int) $pair->subject_id)
                                        ->where($classCol, (int) $pair->class_id);
                                });
                                $hasPair = true;
                            }
                        }
                        if (! $hasPair) {
                            $pairQuery->whereRaw('1 = 0');
                        }
                    });
                    $matched = true;
                }

                if (method_exists($model, 'schoolClass')) {
                    $q->{$matched ? 'orWhereHas' : 'whereHas'}('schoolClass', function (Builder $cq) use ($teacherId): void {
                        $classTable = $cq->getModel()->getTable();
                        $hasClassTeacherCol = DbSchema::hasColumn($classTable, 'teacher_id');
                        $hasClassHomeroomCol = DbSchema::hasColumn($classTable, 'homeroom_teacher_id');

                        $cq->where(function (Builder $sub) use ($teacherId, $hasClassTeacherCol, $hasClassHomeroomCol): void {
                            $inner = false;
                            if ($hasClassTeacherCol) {
                                $sub->where('teacher_id', $teacherId);
                                $inner = true;
                            }
                            if ($hasClassHomeroomCol) {
                                $sub->{$inner ? 'orWhere' : 'where'}('homeroom_teacher_id', $teacherId);
                                $inner = true;
                            }
                            if (! $inner) {
                                $sub->whereRaw('1 = 0');
                            }
                        });
                    });
                    $matched = true;
                }

                if (method_exists($model, 'subject')) {
                    $q->{$matched ? 'orWhereHas' : 'whereHas'}('subject', function (Builder $sq) use ($teacherId): void {
                        $subTable = $sq->getModel()->getTable();
                        if (DbSchema::hasColumn($subTable, 'teacher_id')) {
                            $sq->where('teacher_id', $teacherId);
                        } elseif (method_exists($sq->getModel(), 'teacherSubjectClasses')) {
                            $sq->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($teacherId): void {
                                $tsc->where('teacher_id', $teacherId);
                            });
                        } else {
                            $sq->whereRaw('1 = 0');
                        }
                    });
                    $matched = true;
                }
            }

            if (! $matched) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    protected function buildScheduleData(Request $request): array
    {
        $user = auth()->user();
        $teacher = $this->resolveTeacher($user);
        $teacherId = $this->resolveTeacherId($user, $teacher);

        if (! $this->authorizeAcademicPdf($user, $teacher, $teacherId)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat atau mencetak jadwal pelajaran.');
        }

        $isAdminOrHeadmaster = $this->isAdminOrHeadmaster($user, $teacher, $teacherId);
        $scheduleModel = new Schedule();
        $scheduleTable = $scheduleModel->getTable();
        $daysOrder = $this->defaultDaysOrder();
        $masterTimes = $this->defaultMasterTimes();

        $query = Schedule::query();
        if (method_exists($scheduleModel, 'schoolClass')) {
            $query->with('schoolClass');
        }
        if (method_exists($scheduleModel, 'subject')) {
            $query->with('subject');
        }
        if (method_exists($scheduleModel, 'teacher')) {
            $query->with('teacher');
        }

        if ($request->filled('class_id') && DbSchema::hasColumn($scheduleTable, 'class_id')) {
            $query->where('class_id', (int) $request->class_id);
        }

        if (! $isAdminOrHeadmaster) {
            $this->applyScheduleOwnershipFilter($query, $user, $teacherId);
        }

        if (DbSchema::hasColumn($scheduleTable, 'day_name')) {
            $fieldList = implode(', ', array_map(fn (string $d): string => "'{$d}'", $daysOrder));
            $query->orderByRaw("FIELD(day_name, {$fieldList})");
        }
        if (DbSchema::hasColumn($scheduleTable, 'start_time')) {
            $query->orderBy('start_time', 'asc');
        }

        $schedules = $query->get();

        $class = $request->filled('class_id')
            ? SchoolClass::query()->find($request->class_id)
            : $schedules->first()?->schoolClass;

        if (! $class) {
            $class = new SchoolClass(['name' => 'Semua Kelas']);
        }

        $phase = $this->resolvePhaseFromClass($class);
        $headmaster = Teacher::query()->where('role_type', 'headmaster')->first();
        $school = SchoolProfile::query()->first();

        return [
            'schedules'      => $schedules,
            'schedulesByDay' => $schedules->groupBy('day_name'),
            'daysOrder'      => $daysOrder,
            'masterTimes'    => $masterTimes,
            'class'          => $class,
            'phase'          => $phase,
            'teacher'        => $teacher,
            'headmaster'     => $headmaster,
            'school'         => $school,
            'tanggal'        => Carbon::now()->locale('id')->translatedFormat('d F Y'),
            'titiMangsa'     => Carbon::now()->locale('id')->translatedFormat('d F Y'),
        ];
    }

    public function __invoke(Request $request)
    {
        $data = $this->buildScheduleData($request);

        $pdf = Pdf::loadView('pdf.laporan-jadwal-pelajaran', $data)
            ->setPaper('a4', 'landscape');

        return $pdf->stream('Laporan_Jadwal_Pelajaran.pdf');
    }

    public function preview(Request $request)
    {
        $data = $this->buildScheduleData($request);

        return $this->previewPdf('pdf.laporan-jadwal-pelajaran', $data, 'Laporan_Jadwal_Pelajaran', 'landscape');
    }
}
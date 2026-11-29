<?php

namespace App\Http\Controllers\Pdf;

use App\Http\Controllers\Controller;
use App\Http\Traits\PdfPreviewable;
use App\Models\AcademicCalendar;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\Teacher;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class AcademicCalendarPdfController extends Controller
{
    use PdfPreviewable;

    protected function resolveTeacher($user): ?Teacher
    {
        if (! $user) {
            return null;
        }

        if (method_exists($user, 'resolveTeacher')) {
            $resolved = $user->resolveTeacher();
            if ($resolved instanceof Teacher) {
                return $resolved;
            }
        }

        $teacher = $user->teacher ?? null;
        if ($teacher instanceof \Illuminate\Support\Collection) {
            $teacher = $teacher->first();
        }

        if (! $teacher instanceof Teacher && isset($user->teacher_id)) {
            $teacher = Teacher::find($user->teacher_id);
        }

        if (! $teacher instanceof Teacher) {
            $teacherId = DB::table('acad_teachers')->where('user_id', $user->id)->value('id');
            if ($teacherId) {
                $teacher = Teacher::find($teacherId);
            }
        }

        return $teacher instanceof Teacher ? $teacher : null;
    }

    protected function isAdminOrHeadmaster($user, ?Teacher $teacher): bool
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

        if ($teacher) {
            $teacherRole = strtolower((string) ($teacher->role_type ?? $teacher->role ?? ''));
            if (in_array($teacherRole, ['admin', 'headmaster', 'super_admin'], true)) {
                return true;
            }
        }

        return false;
    }

    protected function userHasCalendarDataForClass($user, ?Teacher $teacher, ?int $classId = null, ?int $subjectId = null): bool
    {
        if (! $user) {
            return false;
        }

        $teacherId = $teacher?->id;
        $calModel = new AcademicCalendar();
        $calTable = $calModel->getTable();
        $hasCalUserCol    = DbSchema::hasColumn($calTable, 'user_id');
        $hasCalTeacherCol = DbSchema::hasColumn($calTable, 'teacher_id');
        $hasClassCol      = DbSchema::hasColumn($calTable, 'class_id');
        $hasSubjectCol    = DbSchema::hasColumn($calTable, 'subject_id');

        $applyOwnership = function (Builder $q) use ($user, $teacherId, $calModel, $hasCalUserCol, $hasCalTeacherCol) {
            $matched = false;

            if ($hasCalUserCol) {
                $q->where('user_id', $user->id);
                $matched = true;
            }

            if ($teacherId) {
                if ($hasCalTeacherCol) {
                    $q->{$matched ? 'orWhere' : 'where'}('teacher_id', $teacherId);
                    $matched = true;
                }

                if (method_exists($calModel, 'learningObjective')) {
                    $q->{$matched ? 'orWhereHas' : 'whereHas'}('learningObjective', function (Builder $subQuery) use ($user, $teacherId) {
                        $loModel = $subQuery->getModel();
                        $loTable = $loModel->getTable();
                        $hasLoTeacherCol = DbSchema::hasColumn($loTable, 'teacher_id');
                        $hasLoUserCol    = DbSchema::hasColumn($loTable, 'user_id');

                        $subQuery->where(function (Builder $lq) use ($user, $teacherId, $loModel, $hasLoTeacherCol, $hasLoUserCol) {
                            $loMatched = false;

                            if ($hasLoTeacherCol) {
                                $lq->where('teacher_id', $teacherId);
                                $loMatched = true;
                            }

                            if ($hasLoUserCol) {
                                $lq->{$loMatched ? 'orWhere' : 'where'}('user_id', $user->id);
                                $loMatched = true;
                            }

                            if (method_exists($loModel, 'sumativeScope')) {
                                $lq->{$loMatched ? 'orWhereHas' : 'whereHas'}('sumativeScope', function (Builder $scopeQuery) use ($user, $teacherId) {
                                    $scopeTable = $scopeQuery->getModel()->getTable();
                                    $hasScopeTeacherCol = DbSchema::hasColumn($scopeTable, 'teacher_id');
                                    $hasScopeUserCol    = DbSchema::hasColumn($scopeTable, 'user_id');

                                    $scopeQuery->where(function (Builder $sq) use ($user, $teacherId, $hasScopeTeacherCol, $hasScopeUserCol) {
                                        $scopeMatched = false;

                                        if ($hasScopeTeacherCol) {
                                            $sq->where('teacher_id', $teacherId);
                                            $scopeMatched = true;
                                        }

                                        if ($hasScopeUserCol) {
                                            $sq->{$scopeMatched ? 'orWhere' : 'where'}('user_id', $user->id);
                                            $scopeMatched = true;
                                        }

                                        if (! $scopeMatched) {
                                            $sq->whereRaw('1 = 0');
                                        }
                                    });
                                });
                            } elseif (! $loMatched) {
                                $lq->whereRaw('1 = 0');
                            }
                        });
                    });
                    $matched = true;
                }
            }

            if (! $matched) {
                $q->whereRaw('1 = 0');
            }
        };

        // 1. Cek data kalender pada kelas/mapel yang diminta
        $specificQuery = AcademicCalendar::query();
        if ($classId && $hasClassCol) {
            $specificQuery->where('class_id', $classId);
        }
        if ($subjectId && $hasSubjectCol) {
            $specificQuery->where('subject_id', $subjectId);
        }
        $specificQuery->where($applyOwnership);

        if ($specificQuery->exists()) {
            return true;
        }

        // 2. Cek apakah guru terkait dengan kelas (wali kelas / guru mapel kelas)
        if ($teacherId && $classId) {
            $class = SchoolClass::find($classId);
            if ($class) {
                $homeroomId = $class->homeroom_teacher_id
                    ?? $class->teacher_id
                    ?? optional($class->homeroomTeacher)->id;

                if ((int) $homeroomId === (int) $teacherId) {
                    return true;
                }

                if (DbSchema::hasTable('acad_teacher_subject_classes')) {
                    $isSubjectTeacher = DB::table('acad_teacher_subject_classes')
                        ->where('teacher_id', $teacherId)
                        ->where('class_id', $classId)
                        ->exists();

                    if ($isSubjectTeacher) {
                        return true;
                    }
                }
            }
        }

        // 3. Fallback: cek apakah user/guru secara umum memiliki data kalender akademik
        return AcademicCalendar::query()->where($applyOwnership)->exists();
    }

    /**
     * Helper untuk validasi hak akses dan kepemilikan data guru yang login.
     */
    private function authorizeAndFilterQuery(Request $request, $query, ?int $classId = null, ?int $subjectId = null)
    {
        $user = auth()->user();
        if (! $user) {
            abort(403, 'Unauthorized. Anda tidak memiliki hak akses.');
        }

        $teacher = $this->resolveTeacher($user);
        $isAdminOrHeadmaster = $this->isAdminOrHeadmaster($user, $teacher);

        if ($isAdminOrHeadmaster) {
            return [$teacher, true];
        }

        if (! $this->userHasCalendarDataForClass($user, $teacher, $classId, $subjectId)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mencetak atau melihat data kalender akademik ini.');
        }

        $teacherId = $teacher?->id;
        $calModel = new AcademicCalendar();
        $calTable = $calModel->getTable();
        $hasCalUserCol    = DbSchema::hasColumn($calTable, 'user_id');
        $hasCalTeacherCol = DbSchema::hasColumn($calTable, 'teacher_id');

        $query->where(function (Builder $q) use ($user, $teacherId, $calModel, $hasCalUserCol, $hasCalTeacherCol) {
            $matched = false;

            if ($hasCalUserCol) {
                $q->where('user_id', $user->id);
                $matched = true;
            }

            if ($teacherId) {
                if ($hasCalTeacherCol) {
                    $q->{$matched ? 'orWhere' : 'where'}('teacher_id', $teacherId);
                    $matched = true;
                }

                if (method_exists($calModel, 'learningObjective')) {
                    $q->{$matched ? 'orWhereHas' : 'whereHas'}('learningObjective', function (Builder $subQuery) use ($user, $teacherId) {
                        $loModel = $subQuery->getModel();
                        $loTable = $loModel->getTable();
                        $hasLoTeacherCol = DbSchema::hasColumn($loTable, 'teacher_id');
                        $hasLoUserCol    = DbSchema::hasColumn($loTable, 'user_id');

                        $subQuery->where(function (Builder $lq) use ($user, $teacherId, $loModel, $hasLoTeacherCol, $hasLoUserCol) {
                            $loMatched = false;

                            if ($hasLoTeacherCol) {
                                $lq->where('teacher_id', $teacherId);
                                $loMatched = true;
                            }

                            if ($hasLoUserCol) {
                                $lq->{$loMatched ? 'orWhere' : 'where'}('user_id', $user->id);
                                $loMatched = true;
                            }

                            if (method_exists($loModel, 'sumativeScope')) {
                                $lq->{$loMatched ? 'orWhereHas' : 'whereHas'}('sumativeScope', function (Builder $scopeQuery) use ($user, $teacherId) {
                                    $scopeTable = $scopeQuery->getModel()->getTable();
                                    $hasScopeTeacherCol = DbSchema::hasColumn($scopeTable, 'teacher_id');
                                    $hasScopeUserCol    = DbSchema::hasColumn($scopeTable, 'user_id');

                                    $scopeQuery->where(function (Builder $sq) use ($user, $teacherId, $hasScopeTeacherCol, $hasScopeUserCol) {
                                        $scopeMatched = false;

                                        if ($hasScopeTeacherCol) {
                                            $sq->where('teacher_id', $teacherId);
                                            $scopeMatched = true;
                                        }

                                        if ($hasScopeUserCol) {
                                            $sq->{$scopeMatched ? 'orWhere' : 'where'}('user_id', $user->id);
                                            $scopeMatched = true;
                                        }

                                        if (! $scopeMatched) {
                                            $sq->whereRaw('1 = 0');
                                        }
                                    });
                                });
                            } elseif (! $loMatched) {
                                $lq->whereRaw('1 = 0');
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

        return [$teacher, false];
    }

    /** Laporan Semester / Bulanan (Matrix Minggu 1-5) */
    public function __invoke(Request $request)
    {
        $request->validate([
            'class_id' => 'required|exists:acad_classes,id',
            'semester' => 'required|in:1,2',
            'year'     => 'required|numeric',
        ]);

        $class = SchoolClass::findOrFail($request->class_id);
        $subject = $request->subject_id ? Subject::find($request->subject_id) : null;
        $headmaster = Teacher::where('role_type', 'headmaster')->first();
        if ($headmaster instanceof \Illuminate\Support\Collection) {
            $headmaster = $headmaster->first();
        }
        $school = SchoolProfile::first();

        $year = (int) $request->year;

        if ($request->semester == '1') {
            $monthsList = [
                7 => 'Juli', 8 => 'Agustus', 9 => 'September',
                10 => 'Oktober', 11 => 'November', 12 => 'Desember',
            ];
            $startDate = "{$year}-07-01";
            $endDate   = "{$year}-12-31";
        } else {
            $monthsList = [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
                4 => 'April', 5 => 'Mei', 6 => 'Juni',
            ];
            $startDate = "{$year}-01-01";
            $endDate   = "{$year}-06-30";
        }

        $query = AcademicCalendar::with(['learningObjective', 'subject'])
            ->where('class_id', $request->class_id)
            ->whereBetween('start_date', [$startDate, $endDate]);

        if ($request->subject_id) {
            $query->where('subject_id', $request->subject_id);
        }

        [$teacher, $isAdminOrHeadmaster] = $this->authorizeAndFilterQuery(
            $request,
            $query,
            (int) $request->class_id,
            $request->subject_id ? (int) $request->subject_id : null
        );

        $events = $query->orderBy('start_date', 'asc')->get();

        $monthlyMatrix = [];
        foreach ($monthsList as $mNum => $mName) {
            $monthlyMatrix[$mNum] = [
                'name'  => $mName,
                'weeks' => [1 => [], 2 => [], 3 => [], 4 => [], 5 => []],
            ];
        }

        foreach ($events as $event) {
            $eventStart = Carbon::parse($event->start_date);
            $mNum = $eventStart->month;

            if (isset($monthlyMatrix[$mNum])) {
                $dayOfMonth = $eventStart->day;
                $weekNumber = (int) ceil($dayOfMonth / 7);
                if ($weekNumber > 5) {
                    $weekNumber = 5;
                }

                $monthlyMatrix[$mNum]['weeks'][$weekNumber][] = $event;
            }
        }

        $pdf = Pdf::loadView('pdf.laporan-kalender-pembelajaran', [
            'class'         => $class,
            'subject'       => $subject,
            'semester'      => $request->semester,
            'year'          => $year,
            'monthlyMatrix' => $monthlyMatrix,
            'school'        => $school,
            'headmaster'    => $headmaster,
            'teacher'       => $teacher,
        ])->setPaper('a4', 'landscape');

        return $pdf->stream("Pemetaan_Pembelajaran_{$class->name}.pdf");
    }

    /**
     * Preview PDF di browser (inline) — sebelum print
     */
    public function preview(Request $request)
    {
        $request->validate([
            'class_id' => 'required|exists:acad_classes,id',
            'semester' => 'required|in:1,2',
            'year'     => 'required|numeric',
        ]);

        $class = SchoolClass::findOrFail($request->class_id);
        $subject = $request->subject_id ? Subject::find($request->subject_id) : null;
        $headmaster = Teacher::where('role_type', 'headmaster')->first();
        if ($headmaster instanceof \Illuminate\Support\Collection) {
            $headmaster = $headmaster->first();
        }
        $school = SchoolProfile::first();

        $year = (int) $request->year;

        if ($request->semester == '1') {
            $monthsList = [
                7 => 'Juli', 8 => 'Agustus', 9 => 'September',
                10 => 'Oktober', 11 => 'November', 12 => 'Desember',
            ];
            $startDate = "{$year}-07-01";
            $endDate   = "{$year}-12-31";
        } else {
            $monthsList = [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
                4 => 'April', 5 => 'Mei', 6 => 'Juni',
            ];
            $startDate = "{$year}-01-01";
            $endDate   = "{$year}-06-30";
        }

        $query = AcademicCalendar::with(['learningObjective', 'subject'])
            ->where('class_id', $request->class_id)
            ->whereBetween('start_date', [$startDate, $endDate]);

        if ($request->subject_id) {
            $query->where('subject_id', $request->subject_id);
        }

        [$teacher, $isAdminOrHeadmaster] = $this->authorizeAndFilterQuery(
            $request,
            $query,
            (int) $request->class_id,
            $request->subject_id ? (int) $request->subject_id : null
        );

        $events = $query->orderBy('start_date', 'asc')->get();

        $monthlyMatrix = [];
        foreach ($monthsList as $mNum => $mName) {
            $monthlyMatrix[$mNum] = [
                'name'  => $mName,
                'weeks' => [1 => [], 2 => [], 3 => [], 4 => [], 5 => []],
            ];
        }

        foreach ($events as $event) {
            $eventStart = Carbon::parse($event->start_date);
            $mNum = $eventStart->month;

            if (isset($monthlyMatrix[$mNum])) {
                $dayOfMonth = $eventStart->day;
                $weekNumber = (int) ceil($dayOfMonth / 7);
                if ($weekNumber > 5) {
                    $weekNumber = 5;
                }

                $monthlyMatrix[$mNum]['weeks'][$weekNumber][] = $event;
            }
        }

        return $this->previewPdf('pdf.laporan-kalender-pembelajaran', [
            'class'         => $class,
            'subject'       => $subject,
            'semester'      => $request->semester,
            'year'          => $year,
            'monthlyMatrix' => $monthlyMatrix,
            'school'        => $school,
            'headmaster'    => $headmaster,
            'teacher'       => $teacher,
        ], "Pemetaan_Pembelajaran_{$class->name}", 'landscape');
    }

    /**
     * Preview Mingguan (inline)
     */
    public function previewWeeklyPdf(Request $request)
    {
        $request->validate([
            'class_id'   => 'required|exists:acad_classes,id',
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after_or_equal:start_date',
        ]);

        $class = SchoolClass::findOrFail($request->class_id);
        $subject = $request->subject_id ? Subject::find($request->subject_id) : null;
        $headmaster = Teacher::where('role_type', 'headmaster')->first();
        if ($headmaster instanceof \Illuminate\Support\Collection) {
            $headmaster = $headmaster->first();
        }
        $school = SchoolProfile::first();

        $query = AcademicCalendar::with(['learningObjective', 'subject'])
            ->where('class_id', $request->class_id)
            ->whereBetween('start_date', [$request->start_date, $request->end_date]);

        if ($request->subject_id) {
            $query->where('subject_id', $request->subject_id);
        }

        [$teacher, $isAdminOrHeadmaster] = $this->authorizeAndFilterQuery(
            $request,
            $query,
            (int) $request->class_id,
            $request->subject_id ? (int) $request->subject_id : null
        );

        $schedules = $query->orderBy('start_date', 'asc')->get();

        return $this->previewPdf('pdf.academic-calendar-weekly', [
            'class'      => $class,
            'subject'    => $subject,
            'schedules'  => $schedules,
            'startDate'  => $request->start_date,
            'endDate'    => $request->end_date,
            'school'     => $school,
            'headmaster' => $headmaster,
            'teacher'    => $teacher,
        ], "Laporan_Mingguan_{$class->name}", 'landscape');
    }
}
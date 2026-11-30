<?php

namespace App\Http\Controllers;

use App\Models\ExamSession;
use App\Models\Formatif;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Sumatif;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class StudentDashboardController extends Controller
{
    /**
     * Halaman dashboard siswa.
     * Hanya bisa diakses oleh siswa yang login.
     */
    public function dashboard($nis)
    {
        $user = Auth::user();

        if (! $user) {
            return redirect('/admin/login')->with('error', 'Silakan login terlebih dahulu.');
        }

        if ($user->role !== 'student') {
            return redirect('/admin')->with('error', 'Akses ditolak. Anda bukan siswa.');
        }

        $student = Student::where('nis', $nis)->first();

        if (! $student) {
            return redirect('/admin/login')->with('error', 'Siswa dengan NIS tersebut tidak ditemukan.');
        }

        if ($user->id !== $student->user_id) {
            return redirect('/admin/login')->with('error', 'Anda tidak berhak mengakses halaman ini.');
        }

        // Ambil ID enrollment siswa (mendukung relasi model atau query langsung)
        $enrollmentIds = collect();
        if (method_exists($student, 'enrollments')) {
            $enrollmentIds = $enrollmentIds->merge($student->enrollments()->pluck('id'));
        }
        if (class_exists(\App\Models\Enrollment::class)) {
            $enrollmentModel = new \App\Models\Enrollment();
            $enrollmentTable = $enrollmentModel->getTable();
            if (Schema::hasColumn($enrollmentTable, 'student_id')) {
                $queryIds = \App\Models\Enrollment::where('student_id', $student->id)->pluck('id');
                $enrollmentIds = $enrollmentIds->merge($queryIds);
            }
        }
        $enrollmentIds = $enrollmentIds->filter()->unique()->values();

        $savings = \App\Models\StudentSavings::where('student_id', $student->id)
            ->orderBy('date', 'desc')
            ->get();

        $totalSavings = $savings->sum('amount');

        // Kehadiran siswa (mendukung student_id dan/atau enrollment_id)
        $attendanceModel = new \App\Models\StudentAttendance();
        $attendanceTable = $attendanceModel->getTable();
        $attendanceQuery = \App\Models\StudentAttendance::query();

        $hasAttStudentCol = Schema::hasColumn($attendanceTable, 'student_id');
        $hasAttEnrollCol  = Schema::hasColumn($attendanceTable, 'enrollment_id');

        if ($hasAttStudentCol && $hasAttEnrollCol && $enrollmentIds->isNotEmpty()) {
            $attendanceQuery->where(function ($q) use ($student, $enrollmentIds) {
                $q->where('student_id', $student->id)
                    ->orWhereIn('enrollment_id', $enrollmentIds);
            });
        } elseif ($hasAttStudentCol) {
            $attendanceQuery->where('student_id', $student->id);
        } elseif ($hasAttEnrollCol && $enrollmentIds->isNotEmpty()) {
            $attendanceQuery->whereIn('enrollment_id', $enrollmentIds);
        }

        $attendances = $attendanceQuery
            ->orderBy('date', 'desc')
            ->orderByDesc('id')
            ->get();

        $normalizedStatuses = $attendances->map(fn ($row) => strtolower(trim((string) ($row->status ?? ''))));
        $presentTokens = ['hadir', 'h', 'present', 'masuk'];

        $attendanceSummary = [
            'total'     => $attendances->count(),
            'non_hadir' => $normalizedStatuses->filter(fn ($s) => $s !== '' && ! in_array($s, $presentTokens, true))->count(),
            'hadir'     => $normalizedStatuses->filter(fn ($s) => in_array($s, $presentTokens, true))->count(),
            'sakit'     => $normalizedStatuses->filter(fn ($s) => in_array($s, ['sakit', 's', 'sick'], true))->count(),
            'izin'      => $normalizedStatuses->filter(fn ($s) => in_array($s, ['izin', 'i', 'permission'], true))->count(),
            'alfa'      => $normalizedStatuses->filter(fn ($s) => in_array($s, ['alfa', 'alpha', 'alpa', 'a', 'absent'], true))->count(),
        ];

        $schedules = \App\Models\Schedule::where('class_id', $student->class_id)
            ->orderByRaw("FIELD(day_name, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu')")
            ->orderBy('start_time')
            ->get();

        $classes = SchoolClass::find($student->class_id);

        $exams = \App\Models\Exam::where('is_active', 1)
            ->where('start_time', '<=', now())
            ->where('end_time', '>=', now())
            ->where(function ($q) use ($student) {
                $q->where('class_room_id', $student->class_id)
                    ->orWhereNull('class_room_id');
            })
            ->orderBy('start_time')
            ->get();

        $materials = \App\Models\Material::where('class_id', $student->class_id)
            ->where('is_active', 1)
            ->orderBy('created_at', 'desc')
            ->get();

        // 1. Nilai Formatif (mendukung enrollment_id dan/atau student_id jika kolom tersedia)
        $formatives = collect();
        $formatifModel = new Formatif();
        $formatifTable = $formatifModel->getTable();
        $formatifWith = [];

        if (method_exists($formatifModel, 'learningObjective')) {
            $formatifWith[] = 'learningObjective';
            if (method_exists(new \App\Models\LearningObjective(), 'subject')) {
                $formatifWith[] = 'learningObjective.subject';
            }
        }
        if (method_exists($formatifModel, 'subject')) {
            $formatifWith[] = 'subject';
        }
        if (method_exists($formatifModel, 'enrollment')) {
            $formatifWith[] = 'enrollment';
        }

        $formatifQuery = Formatif::query();
        if (! empty($formatifWith)) {
            $formatifQuery->with($formatifWith);
        }

        $hasEnrollmentCol = Schema::hasColumn($formatifTable, 'enrollment_id');
        $hasStudentCol    = Schema::hasColumn($formatifTable, 'student_id');

        if ($hasEnrollmentCol && $hasStudentCol && $enrollmentIds->isNotEmpty()) {
            $formatifQuery->where(function ($q) use ($student, $enrollmentIds) {
                $q->whereIn('enrollment_id', $enrollmentIds)
                    ->orWhere('student_id', $student->id);
            });
            $formatives = $formatifQuery->orderByDesc('id')->get();
        } elseif ($hasEnrollmentCol && $enrollmentIds->isNotEmpty()) {
            $formatifQuery->whereIn('enrollment_id', $enrollmentIds)
                ->orderByDesc('id')
                ->get();
        } elseif ($hasStudentCol) {
            $formatifQuery->where('student_id', $student->id)
                ->orderByDesc('id')
                ->get();
        }

        // 2. Nilai Sumatif (grade_sumatifs)
        $sumatives = collect();
        if ($enrollmentIds->isNotEmpty()) {
            $sumatives = Sumatif::with(['subject', 'sumativeScope'])
                ->whereIn('enrollment_id', $enrollmentIds)
                ->orderByDesc('id')
                ->get();
        }

        // 3. Sesi Ujian CBT (cbt_exam_sessions)
        $examSessions = ExamSession::with(['exam'])
            ->where(function ($q) use ($student, $enrollmentIds) {
                $q->where('student_id', $student->id);
                if ($enrollmentIds->isNotEmpty()) {
                    $q->orWhereIn('enrollment_id', $enrollmentIds);
                }
            })
            ->orderByDesc('id')
            ->get();

        // 4. Nilai Akhir (FinalScore)
        $finalscores = collect();
        if (class_exists(\App\Models\FinalScore::class)) {
            $finalModel = new \App\Models\FinalScore();
            $finalTable = $finalModel->getTable();
            $finalQuery = \App\Models\FinalScore::query();

            if (method_exists($finalModel, 'subject')) {
                $finalQuery->with('subject');
            }

            if (method_exists($finalModel, 'enrollment')) {
                $finalQuery->with('enrollment.subject');
            }

            if (Schema::hasColumn($finalTable, 'student_id') && $enrollmentIds->isNotEmpty()) {
                $finalQuery->where(function ($q) use ($student, $enrollmentIds) {
                    $q->where('student_id', $student->id)
                        ->orWhereIn('enrollment_id', $enrollmentIds);
                });
            } elseif (Schema::hasColumn($finalTable, 'student_id')) {
                $finalQuery->where('student_id', $student->id);
            } elseif (Schema::hasColumn($finalTable, 'enrollment_id') && $enrollmentIds->isNotEmpty()) {
                $finalQuery->whereIn('enrollment_id', $enrollmentIds);
            }

            $finalscores = $finalQuery->orderByDesc('id')->get();
        }

        // 5. Nilai Ekstrakurikuler
        $extrakurikulerscores = collect();
        $ekskulModelClass = class_exists(\App\Models\ExtrakurikulerScore::class)
            ? \App\Models\ExtrakurikulerScore::class
            : (class_exists(\App\Models\ExtracurricularScore::class) ? \App\Models\ExtracurricularScore::class : null);

        if ($ekskulModelClass) {
            $ekskulModel = new $ekskulModelClass();
            $ekskulTable = $ekskulModel->getTable();
            $ekskulQuery = $ekskulModelClass::query();

            if (method_exists($ekskulModel, 'extracurricular')) {
                $ekskulQuery->with('extracurricular');
            }
            if (method_exists($ekskulModel, 'extrakurikuler')) {
                $ekskulQuery->with('extrakurikuler');
            }

            if (Schema::hasColumn($ekskulTable, 'student_id')) {
                $ekskulQuery->where('student_id', $student->id);
            } elseif (Schema::hasColumn($ekskulTable, 'enrollment_id') && $enrollmentIds->isNotEmpty()) {
                $ekskulQuery->whereIn('enrollment_id', $enrollmentIds);
            }

            $extrakurikulerscores = $ekskulQuery->orderByDesc('id')->get();
        }

        return view('student.dashboard', compact(
            'student',
            'savings',
            'totalSavings',
            'attendances',
            'attendanceSummary',
            'classes',
            'schedules',
            'exams',
            'materials',
            'formatives',
            'sumatives',
            'examSessions',
            'finalscores',
            'extrakurikulerscores'
        ));
    }
}
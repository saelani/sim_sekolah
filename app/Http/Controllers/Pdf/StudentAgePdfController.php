<?php

namespace App\Http\Controllers\Pdf;

use App\Http\Controllers\Controller;
use App\Http\Traits\PdfPreviewable;
use App\Models\OpsStudentAttendance;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\Teacher;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentAgePdfController extends Controller
{
    use PdfPreviewable;

    protected function resolveTeacher($user): ?Teacher
    {
        if (! $user) {
            return null;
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

        if ($teacher) {
            $teacherRole = strtolower((string) ($teacher->role_type ?? $teacher->role ?? ''));
            if (in_array($teacherRole, ['admin', 'headmaster', 'super_admin'], true)) {
                return true;
            }
        }

        return false;
    }

    protected function userHasAccessToClass($user, ?Teacher $teacher, SchoolClass $class): bool
    {
        if (! $user) {
            return false;
        }

        $teacherId = $teacher?->id;

        if ($teacherId) {
            $homeroomId = $class->homeroom_teacher_id
                ?? $class->teacher_id
                ?? optional($class->homeroomTeacher)->id;

            if ((int) $homeroomId === (int) $teacherId) {
                return true;
            }

            $isSubjectTeacher = DB::table('acad_teacher_subject_classes')
                ->where('teacher_id', $teacherId)
                ->where('class_id', $class->id)
                ->exists();

            if ($isSubjectTeacher) {
                return true;
            }
        }

        return OpsStudentAttendance::query()
            ->where('class_id', $class->id)
            ->where(function ($q) use ($user, $teacherId) {
                $q->where('user_id', $user->id);

                if ($teacherId) {
                    $q->orWhere('teacher_id', $teacherId);
                }
            })
            ->exists();
    }

    /**
     * Validasi hak akses:
     * - Admin & Headmaster selalu diizinkan
     * - Guru diizinkan jika terkait dengan kelas tersebut (wali kelas / guru mapel / data presensi kelas)
     * - Selain itu ditolak (403)
     */
    private function validateClassAccess(SchoolClass $class): ?Teacher
    {
        $user = auth()->user();
        if (! $user) {
            abort(403, 'Unauthorized. Anda tidak memiliki hak akses.');
        }

        $teacher = $this->resolveTeacher($user);

        if ($this->isAdminOrHeadmaster($user, $teacher)) {
            return $teacher;
        }

        if ($this->userHasAccessToClass($user, $teacher, $class)) {
            return $teacher;
        }

        abort(403, 'Anda tidak memiliki hak akses untuk mencetak atau melihat data kelas ini.');
    }

    protected function buildAgeMatrix($students, Carbon $targetDate, array $ageRanges): array
    {
        $matrix = [
            'L' => array_fill_keys($ageRanges, 0),
            'P' => array_fill_keys($ageRanges, 0),
        ];

        foreach ($students as $student) {
            if (empty($student->dob)) {
                continue;
            }

            try {
                $birthDate = $student->dob instanceof Carbon
                    ? $student->dob
                    : Carbon::parse($student->dob);

                if ($birthDate->greaterThanOrEqualTo($targetDate)) {
                    continue;
                }

                $age = (int) $birthDate->diffInYears($targetDate);
                $gender = strtoupper(trim($student->gender ?? ''));

                if (in_array($gender, ['L', 'P'], true) && isset($matrix[$gender][$age])) {
                    $matrix[$gender][$age]++;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return $matrix;
    }

    protected function resolveHeadmaster(): ?Teacher
    {
        $headmaster = Teacher::where('role_type', 'headmaster')->first();

        if ($headmaster instanceof \Illuminate\Support\Collection) {
            $headmaster = $headmaster->first();
        }

        return $headmaster instanceof Teacher ? $headmaster : null;
    }

    /** Laporan Rekapitulasi Usia Siswa Bulanan */
    public function monthlyPdf(Request $request)
    {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '300');

        $request->validate([
            'class_id' => 'required',
            'month'    => 'required|integer|between:1,12',
            'year'     => 'required|integer',
        ]);

        Carbon::setLocale('id');

        $class = SchoolClass::with('homeroomTeacher')->find($request->class_id);
        if (! $class) {
            return response()->json(['message' => 'Data Kelas tidak ditemukan.'], 404);
        }

        $teacher = $this->validateClassAccess($class) ?? $class->homeroomTeacher;
        $school = SchoolProfile::first();
        $headmaster = $this->resolveHeadmaster();

        $month = (int) $request->month;
        $year  = (int) $request->year;
        $targetDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        $students = Student::where('class_id', $request->class_id)
            ->get()
            ->makeHidden(['photo_url']);

        $ageRanges = range(6, 14);
        $matrix = $this->buildAgeMatrix($students, $targetDate, $ageRanges);

        $pdf = Pdf::loadView('pdf.laporan-usia-bulanan', [
            'class'      => $class,
            'school'     => $school,
            'headmaster' => $headmaster,
            'teacher'    => $teacher,
            'year'       => $year,
            'month'      => $month,
            'monthName'  => $targetDate->translatedFormat('F Y'),
            'matrix'     => $matrix,
            'ageRanges'  => $ageRanges,
            'titiMangsa' => $targetDate->translatedFormat('d F Y'),
        ])->setPaper('a4', 'landscape');

        return $pdf->stream("Laporan_Usia_Bulanan_{$class->name}.pdf");
    }

    /** Laporan Rekapitulasi Usia Siswa Tahunan (Juli - Juni) */
    public function yearlyPdf(Request $request)
    {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '300');

        $request->validate([
            'class_id' => 'required',
            'year'     => 'required|integer',
        ]);

        Carbon::setLocale('id');

        $class = SchoolClass::with('homeroomTeacher')->find($request->class_id);
        if (! $class) {
            return response()->json(['message' => 'Data Kelas tidak ditemukan.'], 404);
        }

        $teacher = $this->validateClassAccess($class) ?? $class->homeroomTeacher;
        $school = SchoolProfile::first();
        $headmaster = $this->resolveHeadmaster();

        $startYear = (int) $request->year;
        $academicYear = "{$startYear}/" . ($startYear + 1);

        $academicMonths = [
            ['m' => 7,  'y' => $startYear],
            ['m' => 8,  'y' => $startYear],
            ['m' => 9,  'y' => $startYear],
            ['m' => 10, 'y' => $startYear],
            ['m' => 11, 'y' => $startYear],
            ['m' => 12, 'y' => $startYear],
            ['m' => 1,  'y' => $startYear + 1],
            ['m' => 2,  'y' => $startYear + 1],
            ['m' => 3,  'y' => $startYear + 1],
            ['m' => 4,  'y' => $startYear + 1],
            ['m' => 5,  'y' => $startYear + 1],
            ['m' => 6,  'y' => $startYear + 1],
        ];

        $students = Student::where('class_id', $request->class_id)
            ->get()
            ->makeHidden(['photo_url']);

        $ageRanges = range(6, 14);
        $monthlyData = [];

        foreach ($academicMonths as $item) {
            $targetDate = Carbon::createFromDate($item['y'], $item['m'], 1)->endOfMonth();

            $monthlyData[] = [
                'month_name' => $targetDate->translatedFormat('F Y'),
                'matrix'     => $this->buildAgeMatrix($students, $targetDate, $ageRanges),
            ];
        }

        $lastMonthDate = Carbon::createFromDate($startYear + 1, 6, 1)->endOfMonth();

        $pdf = Pdf::loadView('pdf.laporan-usia-tahunan', [
            'class'        => $class,
            'school'       => $school,
            'headmaster'   => $headmaster,
            'teacher'      => $teacher,
            'academicYear' => $academicYear,
            'monthlyData'  => $monthlyData,
            'ageRanges'    => $ageRanges,
            'titiMangsa'   => $lastMonthDate->translatedFormat('d F Y'),
        ])->setPaper('a4', 'landscape');

        return $pdf->stream("Laporan_Usia_Tahunan_{$class->name}.pdf");
    }

    /** Preview PDF di browser (inline) — sebelum print */
    public function preview(Request $request)
    {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '300');

        $request->validate([
            'class_id' => 'required',
            'month'    => 'required|integer|between:1,12',
            'year'     => 'required|integer',
        ]);

        Carbon::setLocale('id');

        $class = SchoolClass::with('homeroomTeacher')->find($request->class_id);
        if (! $class) {
            return response()->json(['message' => 'Data Kelas tidak ditemukan.'], 404);
        }

        $teacher = $this->validateClassAccess($class) ?? $class->homeroomTeacher;
        $school = SchoolProfile::first();
        $headmaster = $this->resolveHeadmaster();

        $month = (int) $request->month;
        $year  = (int) $request->year;
        $targetDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        $students = Student::where('class_id', $request->class_id)
            ->get()
            ->makeHidden(['photo_url']);

        $ageRanges = range(6, 14);
        $matrix = $this->buildAgeMatrix($students, $targetDate, $ageRanges);

        return $this->previewPdf('pdf.laporan-usia-bulanan', [
            'class'      => $class,
            'school'     => $school,
            'headmaster' => $headmaster,
            'teacher'    => $teacher,
            'year'       => $year,
            'month'      => $month,
            'monthName'  => $targetDate->translatedFormat('F Y'),
            'matrix'     => $matrix,
            'ageRanges'  => $ageRanges,
            'titiMangsa' => $targetDate->translatedFormat('d F Y'),
        ], "Laporan_Usia_Bulanan_{$class->name}", 'landscape');
    }

    /** Preview Laporan Usia Tahunan (inline) */
    public function previewYearly(Request $request)
    {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '300');

        $request->validate([
            'class_id' => 'required',
            'year'     => 'required|integer',
        ]);

        Carbon::setLocale('id');

        $class = SchoolClass::with('homeroomTeacher')->find($request->class_id);
        if (! $class) {
            return response()->json(['message' => 'Data Kelas tidak ditemukan.'], 404);
        }

        $teacher = $this->validateClassAccess($class) ?? $class->homeroomTeacher;
        $school = SchoolProfile::first();
        $headmaster = $this->resolveHeadmaster();

        $startYear = (int) $request->year;
        $academicYear = "{$startYear}/" . ($startYear + 1);

        $academicMonths = [
            ['m' => 7,  'y' => $startYear],
            ['m' => 8,  'y' => $startYear],
            ['m' => 9,  'y' => $startYear],
            ['m' => 10, 'y' => $startYear],
            ['m' => 11, 'y' => $startYear],
            ['m' => 12, 'y' => $startYear],
            ['m' => 1,  'y' => $startYear + 1],
            ['m' => 2,  'y' => $startYear + 1],
            ['m' => 3,  'y' => $startYear + 1],
            ['m' => 4,  'y' => $startYear + 1],
            ['m' => 5,  'y' => $startYear + 1],
            ['m' => 6,  'y' => $startYear + 1],
        ];

        $students = Student::where('class_id', $request->class_id)
            ->get()
            ->makeHidden(['photo_url']);

        $ageRanges = range(6, 14);
        $monthlyData = [];

        foreach ($academicMonths as $item) {
            $targetDate = Carbon::createFromDate($item['y'], $item['m'], 1)->endOfMonth();

            $monthlyData[] = [
                'month_name' => $targetDate->translatedFormat('F Y'),
                'matrix'     => $this->buildAgeMatrix($students, $targetDate, $ageRanges),
            ];
        }

        $lastMonthDate = Carbon::createFromDate($startYear + 1, 6, 1)->endOfMonth();

        return $this->previewPdf('pdf.laporan-usia-tahunan', [
            'class'        => $class,
            'school'       => $school,
            'headmaster'   => $headmaster,
            'teacher'      => $teacher,
            'academicYear' => $academicYear,
            'monthlyData'  => $monthlyData,
            'ageRanges'    => $ageRanges,
            'titiMangsa'   => $lastMonthDate->translatedFormat('d F Y'),
        ], "Laporan_Usia_Tahunan_{$class->name}", 'landscape');
    }
}
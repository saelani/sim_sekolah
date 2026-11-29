<?php

namespace App\Http\Controllers\Pdf;

use App\Http\Controllers\Controller;
use App\Http\Traits\PdfPreviewable;
use App\Models\OpsStudentSavings;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\Teacher;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentSavingPdfController extends Controller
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

    protected function userHasSavingsAccessForClass($user, ?Teacher $teacher, SchoolClass $class): bool
    {
        if (! $user) {
            return false;
        }

        $teacherId = $teacher?->id;
        $studentIds = Student::where('class_id', $class->id)->pluck('id');

        // Cek apakah user ini memiliki data tabungan pada siswa di kelas tersebut
        if ($studentIds->isNotEmpty()) {
            $hasClassSavings = \App\Models\StudentSavings::query()
                ->whereIn('student_id', $studentIds)
                ->where('user_id', $user->id)
                ->exists();

            if ($hasClassSavings) {
                return true;
            }
        }

        // Cek apakah guru adalah wali kelas atau guru mapel pada kelas tersebut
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

        // Cek apakah user ini memiliki data tabungan miliknya sendiri secara umum
        return \App\Models\StudentSavings::query()
            ->where('user_id', $user->id)
            ->exists();
    }

    /**
     * Helper untuk validasi hak akses dan kepemilikan data/kelas user yang login.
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

        if ($this->userHasSavingsAccessForClass($user, $teacher, $class)) {
            return $teacher;
        }

        abort(403, 'Anda tidak memiliki hak akses untuk mencetak atau melihat laporan tabungan kelas ini.');
    }

    protected function buildReportData(Request $request): array
    {
        $class = SchoolClass::with('homeroomTeacher')->findOrFail($request->class_id);

        $teacher = $this->validateClassAccess($class);
        if (! $teacher) {
            $teacher = $class->homeroomTeacher;
        }

        $headmaster = Teacher::where('role_type', 'headmaster')->first();
        if ($headmaster instanceof \Illuminate\Support\Collection) {
            $headmaster = $headmaster->first();
        }

        $school = SchoolProfile::first() ?? new SchoolProfile();

        $city = $school->city ?? $school->district ?? 'Sekolah';
        $formattedDate = Carbon::parse($request->end_date)->translatedFormat('d F Y');
        $titiMangsa = "{$city}, {$formattedDate}";

        $students = Student::where('class_id', $request->class_id)
            ->orderBy('name', 'asc')
            ->get();

        $summary = $students->map(function ($student) use ($request) {
            $prevSavings = OpsStudentSavings::where('student_id', $student->id)
                ->where('date', '<', $request->start_date);
            $prevIn  = (clone $prevSavings)->where('type', 'in')->sum('amount');
            $prevOut = (clone $prevSavings)->where('type', 'out')->sum('amount');
            $saldoLalu = $prevIn - $prevOut;

            $currentSavings = OpsStudentSavings::where('student_id', $student->id)
                ->whereBetween('date', [$request->start_date, $request->end_date]);
            $setorSekarang = $currentSavings->where('type', 'in')->sum('amount');

            $totalSekarang = $saldoLalu + $setorSekarang;

            return [
                'nisn'           => $student->nis ?? '-',
                'name'           => $student->name,
                'saldo_lalu'     => (float) $saldoLalu,
                'setor_sekarang' => (float) $setorSekarang,
                'total_sekarang' => (float) $totalSekarang,
            ];
        });

        return [
            'class'              => $class,
            'summary'            => $summary,
            'startDate'          => $request->start_date,
            'endDate'            => $request->end_date,
            'school'             => $school,
            'headmaster'         => $headmaster,
            'teacher'            => $teacher,
            'titiMangsa'         => $titiMangsa,
            'grandTotalLalu'     => $summary->sum('saldo_lalu'),
            'grandSetorSekarang' => $summary->sum('setor_sekarang'),
            'grandTotalSekarang' => $summary->sum('total_sekarang'),
        ];
    }

    public function __invoke(Request $request)
    {
        $request->validate([
            'class_id'   => 'required|exists:acad_classes,id',
            'start_date' => 'required|date',
            'end_date'   => 'required|date',
        ]);

        $data = $this->buildReportData($request);

        $pdf = Pdf::loadView('pdf.laporan-tabungan-siswa', $data)
            ->setPaper('a4', 'landscape');

        return $pdf->stream("Laporan_Tabungan_Kelas_{$data['class']->name}.pdf");
    }

    /**
     * Preview PDF di browser (inline) — sebelum print.
     */
    public function preview(Request $request)
    {
        $request->validate([
            'class_id'   => 'required|exists:acad_classes,id',
            'start_date' => 'required|date',
            'end_date'   => 'required|date',
        ]);

        $data = $this->buildReportData($request);

        return $this->previewPdf(
            'pdf.laporan-tabungan-siswa',
            $data,
            "Laporan_Tabungan_Kelas_{$data['class']->name}",
            'landscape'
        );
    }
}
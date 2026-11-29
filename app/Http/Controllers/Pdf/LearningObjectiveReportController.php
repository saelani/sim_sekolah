<?php

namespace App\Http\Controllers\Pdf;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pdf\Concerns\AuthorizesAcademicPdf;
use App\Http\Traits\PdfPreviewable;
use App\Models\LearningObjective;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\Teacher;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema as DbSchema;

class LearningObjectiveReportController extends Controller
{
    use AuthorizesAcademicPdf;
    use PdfPreviewable;

    protected function applyLoOwnershipFilter($query, $user, ?int $teacherId)
    {
        $model = new LearningObjective();
        $table = $model->getTable();
        $hasUserCol    = DbSchema::hasColumn($table, 'user_id');
        $hasTeacherCol = DbSchema::hasColumn($table, 'teacher_id');

        return $query->where(function (Builder $q) use ($user, $teacherId, $model, $hasUserCol, $hasTeacherCol) {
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

                if (method_exists($model, 'sumativeScope')) {
                    $q->{$matched ? 'orWhereHas' : 'whereHas'}('sumativeScope', function (Builder $sq) use ($user, $teacherId) {
                        $scopeTable = $sq->getModel()->getTable();
                        $hasScopeTeacherCol = DbSchema::hasColumn($scopeTable, 'teacher_id');
                        $hasScopeUserCol    = DbSchema::hasColumn($scopeTable, 'user_id');

                        $sq->where(function (Builder $sub) use ($user, $teacherId, $hasScopeTeacherCol, $hasScopeUserCol) {
                            $inner = false;
                            if ($hasScopeTeacherCol) {
                                $sub->where('teacher_id', $teacherId);
                                $inner = true;
                            }
                            if ($hasScopeUserCol) {
                                $sub->{$inner ? 'orWhere' : 'where'}('user_id', $user->id);
                                $inner = true;
                            }
                            if (! $inner) {
                                $sub->whereRaw('1 = 0');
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

    protected function buildLoData(Request $request): array
    {
        $user = auth()->user();
        $teacher = $this->resolveTeacher($user);
        $teacherId = $this->resolveTeacherId($user, $teacher);

        if (! $this->authorizeAcademicPdf($user, $teacher, $teacherId)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat atau mencetak capaian pembelajaran.');
        }

        $isAdminOrHeadmaster = $this->isAdminOrHeadmaster($user, $teacher, $teacherId);
        $loModel = new LearningObjective();
        $loTable = $loModel->getTable();

        $query = LearningObjective::query();
        if (method_exists($loModel, 'subject')) {
            $query->with('subject');
        }
        if (method_exists($loModel, 'sumativeScope')) {
            $query->with('sumativeScope');
        }

        if ($request->filled('subject_id') && DbSchema::hasColumn($loTable, 'subject_id')) {
            $query->where('subject_id', $request->subject_id);
        }

        if ($request->filled('class_id') && DbSchema::hasColumn($loTable, 'class_id')) {
            $query->where('class_id', $request->class_id);
        }

        if (! $isAdminOrHeadmaster) {
            $this->applyLoOwnershipFilter($query, $user, $teacherId);
        }

        $objectives = $query->orderBy('id', 'asc')->get();
        $class = $request->filled('class_id') ? SchoolClass::find($request->class_id) : null;
        $subject = $request->filled('subject_id') ? Subject::find($request->subject_id) : null;
        $headmaster = Teacher::where('role_type', 'headmaster')->first();
        $school = SchoolProfile::first();

        $selectedLevel = $class?->name
            ?? ($request->input('level') ?? ($request->input('phase') ?? ($objectives->first()?->phase ?? 'Semua Kelas')));

        $selectedSemester = $request->input('semester')
            ?? ($objectives->first()?->semester ?? 'Semua Semester');

        return [
            'objectives'         => $objectives,
            'learningObjectives' => $objectives,
            'class'              => $class,
            'subject'            => $subject,
            'teacher'            => $teacher,
            'headmaster'         => $headmaster,
            'school'             => $school,
            'selectedLevel'      => $selectedLevel,
            'selectedSemester'   => $selectedSemester,
            'tanggal'            => Carbon::now()->translatedFormat('d F Y'),
        ];
    }

    public function generatePdf(Request $request)
    {
        $data = $this->buildLoData($request);

        $pdf = Pdf::loadView('pdf.laporan-capaian-pembelajaran', $data)
            ->setPaper('a4', 'portrait');

        return $pdf->stream('Laporan_Capaian_Pembelajaran.pdf');
    }

    public function preview(Request $request)
    {
        $data = $this->buildLoData($request);

        return $this->previewPdf('pdf.laporan-capaian-pembelajaran', $data, 'Laporan_Capaian_Pembelajaran', 'portrait');
    }
}
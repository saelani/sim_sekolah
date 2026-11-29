<?php

namespace App\Http\Controllers\Pdf;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pdf\Concerns\AuthorizesAcademicPdf;
use App\Http\Traits\PdfPreviewable;
use App\Models\Material;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\Teacher;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema as DbSchema;

class MaterialPdfController extends Controller
{
    use AuthorizesAcademicPdf;
    use PdfPreviewable;

    protected function applyMaterialOwnershipFilter($query, $user, ?int $teacherId)
    {
        $model = new Material();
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

                if (method_exists($model, 'schoolClass')) {
                    $q->{$matched ? 'orWhereHas' : 'whereHas'}('schoolClass', function (Builder $cq) use ($teacherId) {
                        $classTable = $cq->getModel()->getTable();
                        $hasClassTeacherCol  = DbSchema::hasColumn($classTable, 'teacher_id');
                        $hasClassHomeroomCol = DbSchema::hasColumn($classTable, 'homeroom_teacher_id');

                        $cq->where(function (Builder $sub) use ($teacherId, $hasClassTeacherCol, $hasClassHomeroomCol) {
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
                    $q->{$matched ? 'orWhereHas' : 'whereHas'}('subject', function (Builder $sq) use ($teacherId) {
                        $subTable = $sq->getModel()->getTable();
                        if (DbSchema::hasColumn($subTable, 'teacher_id')) {
                            $sq->where('teacher_id', $teacherId);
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

    protected function buildMaterialData(Request $request): array
    {
        $user = auth()->user();
        $teacher = $this->resolveTeacher($user);
        $teacherId = $this->resolveTeacherId($user, $teacher);

        if (! $this->authorizeAcademicPdf($user, $teacher, $teacherId)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat atau mencetak materi belajar.');
        }

        $isAdminOrHeadmaster = $this->isAdminOrHeadmaster($user, $teacher, $teacherId);
        $materialModel = new Material();
        $materialTable = $materialModel->getTable();

        $query = Material::query();
        if (method_exists($materialModel, 'schoolClass')) {
            $query->with('schoolClass');
        }
        if (method_exists($materialModel, 'subject')) {
            $query->with('subject');
        }

        if ($request->filled('class_id') && DbSchema::hasColumn($materialTable, 'class_id')) {
            $query->where('class_id', $request->class_id);
        }

        if ($request->filled('subject_id') && DbSchema::hasColumn($materialTable, 'subject_id')) {
            $query->where('subject_id', $request->subject_id);
        }

        if (! $isAdminOrHeadmaster) {
            $this->applyMaterialOwnershipFilter($query, $user, $teacherId);
        }

        $materials = $query->orderBy('id', 'asc')->get();
        $class = $request->filled('class_id') ? SchoolClass::find($request->class_id) : null;
        $subject = $request->filled('subject_id') ? Subject::find($request->subject_id) : null;
        $headmaster = Teacher::where('role_type', 'headmaster')->first();
        $school = SchoolProfile::first();

        return [
            'materials'  => $materials,
            'class'      => $class,
            'subject'    => $subject,
            'teacher'    => $teacher,
            'headmaster' => $headmaster,
            'school'     => $school,
            'tanggal'    => Carbon::now()->translatedFormat('d F Y'),
        ];
    }

    public function generatePdf(Request $request)
    {
        $data = $this->buildMaterialData($request);

        $pdf = Pdf::loadView('pdf.laporan-materi-belajar', $data)
            ->setPaper('a4', 'portrait');

        return $pdf->stream('Laporan_Materi_Belajar.pdf');
    }

    public function preview(Request $request)
    {
        $data = $this->buildMaterialData($request);

        return $this->previewPdf('pdf.laporan-materi-belajar', $data, 'Laporan_Materi_Belajar', 'portrait');
    }
}
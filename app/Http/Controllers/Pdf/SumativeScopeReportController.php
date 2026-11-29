<?php

namespace App\Http\Controllers\Pdf;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pdf\Concerns\AuthorizesAcademicPdf;
use App\Http\Traits\PdfPreviewable;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\SumativeScope;
use App\Models\Teacher;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema as DbSchema;

class SumativeScopeReportController extends Controller
{
    use AuthorizesAcademicPdf;
    use PdfPreviewable;

    protected function applyScopeOwnershipFilter($query, $user, ?int $teacherId)
    {
        $model = new SumativeScope();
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

    protected function buildReportData(Request $request): array
    {
        $user = auth()->user();
        $teacher = $this->resolveTeacher($user);
        $teacherId = $this->resolveTeacherId($user, $teacher);

        if (! $this->authorizeAcademicPdf($user, $teacher, $teacherId)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat atau mencetak laporan lingkup materi.');
        }

        $isAdminOrHeadmaster = $this->isAdminOrHeadmaster($user, $teacher, $teacherId);

        $query = SumativeScope::query();

        if (method_exists(new SumativeScope(), 'subject')) {
            $query->with('subject');
        }
        if (method_exists(new SumativeScope(), 'schoolClass')) {
            $query->with('schoolClass');
        }

        $scopeTable = (new SumativeScope())->getTable();

        if ($request->filled('class_id') && DbSchema::hasColumn($scopeTable, 'class_id')) {
            $query->where('class_id', $request->class_id);
        }

        if ($request->filled('subject_id') && DbSchema::hasColumn($scopeTable, 'subject_id')) {
            $query->where('subject_id', $request->subject_id);
        }

        if (! $isAdminOrHeadmaster) {
            $this->applyScopeOwnershipFilter($query, $user, $teacherId);
        }

        $scopes = $query->orderBy('id', 'asc')->get();
        $class = $request->filled('class_id') ? SchoolClass::find($request->class_id) : null;
        $subject = $request->filled('subject_id') ? Subject::find($request->subject_id) : null;
        $headmaster = Teacher::where('role_type', 'headmaster')->first();
        $school = SchoolProfile::first();

        return [
            'scopes'     => $scopes,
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
        $data = $this->buildReportData($request);

        $pdf = Pdf::loadView('pdf.laporan-lingkup-materi', $data)
            ->setPaper('a4', 'portrait');

        return $pdf->stream('Laporan_Lingkup_Materi.pdf');
    }

    public function preview(Request $request)
    {
        $data = $this->buildReportData($request);

        return $this->previewPdf('pdf.laporan-lingkup-materi', $data, 'Laporan_Lingkup_Materi', 'portrait');
    }
}
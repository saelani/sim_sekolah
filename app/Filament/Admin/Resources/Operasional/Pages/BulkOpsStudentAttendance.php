<?php

namespace App\Filament\Admin\Resources\Operasional\Pages;

use App\Filament\Admin\Resources\Operasional\OpsStudentAttendanceResource;
use App\Models\OpsStudentAttendance;
use App\Models\Student;
use App\Models\Teacher;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BulkOpsStudentAttendance extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = OpsStudentAttendanceResource::class;

    protected string $view = 'filament.admin.bulk-student-attendance';

    protected static ?string $title = 'Input Kehadiran Massal Siswa';

    public ?array $data = [];

    public function getMaxWidth(): MaxWidth | string | null
    {
        return MaxWidth::Full;
    }

    public function mount(): void
    {
        $today = now()->format('Y-m-d');

        $this->form->fill([
            'date'     => $today,
            'status'   => 'Hadir',
            'students' => $this->loadAllStudentsData($today),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Parameter Kehadiran Massal')
                    ->description('Tentukan tanggal dan status default, lalu ubah per siswa pada lembar kerja di bawah jika diperlukan.')
                    ->schema([
                        DatePicker::make('date')
                            ->label('Tanggal Kehadiran')
                            ->default(now()->format('Y-m-d'))
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                $date = $state ?: now()->format('Y-m-d');
                                $set('students', $this->loadAllStudentsData($date));
                            })
                            ->required(),

                        Select::make('status')
                            ->label('Status Default')
                            ->options([
                                'Hadir' => 'Hadir',
                                'Sakit' => 'Sakit',
                                'Izin'  => 'Izin',
                                'Alpa'  => 'Alpa',
                            ])
                            ->default('Hadir')
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                if (! $state) {
                                    return;
                                }

                                $rows = $this->data['students'] ?? [];
                                foreach ($rows as &$row) {
                                    $row['status'] = $state;
                                }
                                unset($row);

                                $set('students', $rows);
                            })
                            ->required(),
                    ])->columns(2),
            ])
            ->statePath('data');
    }

    protected function resolveTeacherId(?object $user): ?int
    {
        if (! $user) {
            return null;
        }

        if (method_exists(OpsStudentAttendanceResource::class, 'getCurrentTeacherId')) {
            $id = OpsStudentAttendanceResource::getCurrentTeacherId($user);
            if ($id) {
                return (int) $id;
            }
        }

        $teacher = Teacher::where('user_id', $user->id)->first();
        if ($teacher) {
            return (int) $teacher->id;
        }

        $acadTeacherId = DB::table('acad_teachers')->where('user_id', $user->id)->value('id');

        return $acadTeacherId ? (int) $acadTeacherId : null;
    }

    protected function loadAllStudentsData(?string $date = null): array
    {
        $date = $date ?: ($this->data['date'] ?? now()->format('Y-m-d'));
        $defaultStatus = $this->data['status'] ?? 'Hadir';

        $user = Auth::user();
        $isPrivileged = OpsStudentAttendanceResource::isPrivilegedUser($user);
        $teacherId = $this->resolveTeacherId($user);

        $query = Student::query()->orderBy('name', 'asc');

        if (! $isPrivileged) {
            $allowedClassIds = OpsStudentAttendanceResource::getAccessibleClassIds();

            if (! empty($allowedClassIds)) {
                $query->whereIn('class_id', $allowedClassIds);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $students = $query->get();

        $existingQuery = OpsStudentAttendance::whereIn('student_id', $students->pluck('id'))
            ->whereDate('date', $date);

        // Ambil catatan milik guru/user yang sedang login agar tidak tertukar dengan guru mapel lain di hari yang sama
        if (! $isPrivileged) {
            $existingQuery->where(function ($q) use ($user, $teacherId) {
                $hasFilter = false;
                if ($teacherId) {
                    $q->where('teacher_id', $teacherId);
                    $hasFilter = true;
                }
                if ($user) {
                    $q->{$hasFilter ? 'orWhere' : 'where'}('user_id', $user->id);
                }
            });
        }

        $existingRecords = $existingQuery->get()->keyBy('student_id');

        return $students->map(function ($student) use ($existingRecords, $defaultStatus) {
            $existing = $existingRecords->get($student->id);

            return [
                'student_id'   => $student->id,
                'class_id'     => $existing?->class_id ?? $student->class_id,
                'student_name' => $student->name,
                'nis'          => $student->nis ?? '-',
                'status'       => $existing?->status ?? $defaultStatus,
                'notes'        => $existing?->notes ?? '',
            ];
        })->values()->toArray();
    }

    public function save(): void
    {
        $formData = $this->form->getState();

        $date = $formData['date'] ?? now()->format('Y-m-d');
        $students = $this->data['students'] ?? [];

        $user = Auth::user();
        $teacherId = $this->resolveTeacherId($user);

        $countSaved = 0;

        try {
            DB::beginTransaction();

            foreach ($students as $student) {
                $statusVal = $student['status'] ?? 'Hadir';
                $studentId = $student['student_id'];
                $notes = isset($student['notes']) && trim((string) $student['notes']) !== ''
                    ? trim((string) $student['notes'])
                    : null;

                if (strtolower((string) $statusVal) === 'hadir') {
                    $deleteQuery = OpsStudentAttendance::where('student_id', $studentId)
                        ->whereDate('date', $date);

                    if ($teacherId) {
                        $deleteQuery->where('teacher_id', $teacherId);
                    } elseif ($user) {
                        $deleteQuery->where('user_id', $user->id);
                    }

                    $deleteQuery->delete();
                    continue;
                }

                $matchAttributes = [
                    'student_id' => $studentId,
                    'date'       => $date,
                ];

                if ($teacherId) {
                    $matchAttributes['teacher_id'] = $teacherId;
                } elseif ($user) {
                    $matchAttributes['user_id'] = $user->id;
                }

                OpsStudentAttendance::updateOrCreate(
                    $matchAttributes,
                    [
                        'class_id'   => $student['class_id'] ?? $this->getStudentClassId($studentId),
                        'teacher_id' => $teacherId,
                        'user_id'    => $user?->id,
                        'status'     => $statusVal,
                        'notes'      => $notes,
                    ]
                );

                $countSaved++;
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            Notification::make()
                ->title('Terjadi Kesalahan')
                ->body('Gagal menyimpan data: ' . $e->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('Berhasil Disimpan')
            ->body("Sebanyak {$countSaved} data ketidakhadiran siswa berhasil diperbarui.")
            ->success()
            ->send();

        $this->redirect(OpsStudentAttendanceResource::getUrl('index'));
    }

    protected function getStudentClassId(int $studentId): ?int
    {
        $student = Student::find($studentId);

        return $student ? $student->class_id : null;
    }
}
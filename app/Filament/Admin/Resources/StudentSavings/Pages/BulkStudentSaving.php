<?php

namespace App\Filament\Admin\Resources\StudentSavings\Pages;

use App\Filament\Admin\Resources\StudentSavings\StudentSavingResource;
use App\Models\Student;
use App\Models\StudentSavings;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BulkStudentSaving extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = StudentSavingResource::class;

    protected string $view = 'filament.admin.bulk-student-saving';

    protected static ?string $title = 'Input Tabungan Massal Siswa';

    public ?array $data = [];

    public function getMaxWidth(): MaxWidth | string | null
    {
        return MaxWidth::Full;
    }

    public function mount(): void
    {
        $this->form->fill([
            'date'     => now()->format('Y-m-d'),
            'type'     => 'in',
            'students' => $this->loadAllStudentsData(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Parameter Transaksi')
                    ->description('Tentukan tanggal dan jenis transaksi, lalu isi nominal pada lembar kerja Excel di bawah.')
                    ->schema([
                        DatePicker::make('date')
                            ->label('Tanggal Transaksi')
                            ->default(now()->format('Y-m-d'))
                            ->required(),

                        Select::make('type')
                            ->label('Jenis Transaksi')
                            ->options([
                                'in'  => 'Setor (Masuk)',
                                'out' => 'Tarik (Keluar)',
                            ])
                            ->default('in')
                            ->live()
                            ->required(),
                    ])->columns(2),
            ])
            ->statePath('data');
    }

    protected function loadAllStudentsData(): array
    {
        $query = Student::query()->orderBy('name', 'asc');

        $user = Auth::user();
        $userRole = strtolower((string) ($user?->role ?? $user?->role_type ?? ''));

        if (! in_array($userRole, ['admin', 'headmaster', 'super_admin']) && ! ($user?->is_admin ?? false)) {
            $teacherId = $user?->teacher?->first()?->id
                ?? ($user ? DB::table('acad_teachers')->where('user_id', $user->id)->value('id') : null);

            if ($teacherId) {
                $homeroomClassIds = DB::table('acad_classes')->where('teacher_id', $teacherId)->pluck('id')->toArray();
                $subjectClassIds  = DB::table('acad_teacher_subject_classes')->where('teacher_id', $teacherId)->pluck('class_id')->toArray();
                $allowedClassIds  = array_unique(array_merge($homeroomClassIds, $subjectClassIds));

                $query->whereIn('class_id', empty($allowedClassIds) ? [0] : $allowedClassIds);
            } else {
                $query->where('id', 0);
            }
        }

        return $query->get()->map(function ($student) {
            return [
                'student_id'   => $student->id,
                'student_name' => $student->name,
                'nis'          => $student->nis ?? '-',
                'amount'       => null,
                'description'  => '',
            ];
        })->values()->toArray();
    }

    public function save(): void
    {
        $formData = $this->form->getState();

        $date     = $formData['date'] ?? now()->format('Y-m-d');
        $type     = $formData['type'] ?? 'in';
        $students = $this->data['students'] ?? [];

        $countSaved = 0;

        try {
            DB::beginTransaction();

            foreach ($students as $student) {
                $rawAmount = $student['amount'] ?? null;

                if (! is_null($rawAmount) && trim((string) $rawAmount) !== '') {
                    $numericAmount = (float) $rawAmount;

                    if ($numericAmount < 0) {
                        throw new \Exception("Nominal untuk {$student['student_name']} tidak boleh negatif.");
                    }

                    if ($numericAmount > 0) {
                        $desc = isset($student['description']) && trim((string) $student['description']) !== ''
                            ? trim((string) $student['description'])
                            : null;

                        StudentSavings::create([
                            'student_id'  => $student['student_id'],
                            'user_id'     => Auth::id(),
                            'date'        => $date,
                            'type'        => $type,
                            'amount'      => $numericAmount,
                            'description' => $desc,
                        ]);

                        $countSaved++;
                    }
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            Notification::make()
                ->title('Error')
                ->body('Gagal menyimpan: ' . $e->getMessage())
                ->danger()
                ->send();

            return;
        }

        if ($countSaved === 0) {
            Notification::make()
                ->title('Informasi')
                ->body('Tidak ada nominal transaksi yang diisi.')
                ->warning()
                ->send();

            return;
        }

        Notification::make()
            ->title('Berhasil Disimpan')
            ->body("Sebanyak {$countSaved} data transaksi tabungan berhasil dicatat.")
            ->success()
            ->send();

        $this->redirect(StudentSavingResource::getUrl('index'));
    }
}   
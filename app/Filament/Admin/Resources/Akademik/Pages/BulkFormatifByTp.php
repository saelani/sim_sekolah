<?php

namespace App\Filament\Admin\Resources\Akademik\Pages;

use App\Filament\Admin\Resources\Akademik\FormatifResource;
use App\Models\Enrollment;
use App\Models\Formatif;
use App\Models\LearningObjective;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class BulkFormatifByTp extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = FormatifResource::class;

    protected string $view = 'filament.admin.bulk-formatif-by-tp';

    protected static ?string $title = 'Input Formatif Massal per TP';

    public ?array $data = [];

    public function getMaxWidth(): MaxWidth | string | null
    {
        return MaxWidth::Full;
    }

    public function mount(): void
    {
        $this->form->fill([
            'class_id'              => null,
            'phase'                 => null,
            'subject_id'            => null,
            'learning_objective_id' => null,
            'type'                  => 'Formatif 1',
            'student_id'            => null,
            'students'              => [],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Parameter Asesmen Formatif')
                    ->description('Pilih Kelas (Fase terisi otomatis), Mata Pelajaran, Tujuan Pembelajaran (TP), dan Tipe Formatif untuk memuat lembar kerja nilai.')
                    ->schema([
                        Select::make('class_id')
                            ->label('Kelas')
                            ->options(fn (): array => static::schoolClassOptions())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                $set('student_id', null);
                                $set('subject_id', null);
                                $set('learning_objective_id', null);

                                $schoolClass = filled($state) ? SchoolClass::query()->find($state) : null;
                                $set('phase', static::resolvePhaseFromClass($schoolClass));

                                $this->loadStudentsData($set);
                            })
                            ->afterStateHydrated(function ($state, Set $set): void {
                                if (blank($state)) {
                                    $set('phase', null);
                                    return;
                                }

                                $schoolClass = SchoolClass::query()->find($state);
                                $set('phase', static::resolvePhaseFromClass($schoolClass));
                            })
                            ->required(),

                        Select::make('phase')
                            ->label('Fase (Otomatis)')
                            ->options([
                                'A' => 'Fase A (Kelas 1–2)',
                                'B' => 'Fase B (Kelas 3–4)',
                                'C' => 'Fase C (Kelas 5–6)',
                            ])
                            ->disabled()
                            ->dehydrated(),

                        Select::make('subject_id')
                            ->label('Mata Pelajaran')
                            ->options(fn (Get $get): array => static::taughtSubjectOptions($get('class_id')))
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('learning_objective_id', null);
                                $this->loadStudentsData($set);
                            })
                            ->required(),

                        Select::make('learning_objective_id')
                            ->label('Tujuan Pembelajaran (TP)')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required()
                            ->options(function (Get $get): array {
                                $subjectId = $get('subject_id');
                                $classId = $get('class_id');

                                if (! $subjectId) {
                                    return [];
                                }

                                $schoolClass = filled($classId) ? SchoolClass::query()->find($classId) : null;
                                $phase = $get('phase') ?? static::resolvePhaseFromClass($schoolClass);
                                $level = $schoolClass?->level !== null ? (int) $schoolClass->level : null;

                                $loModel = new LearningObjective();
                                $loTable = $loModel->getTable();
                                $hasPhaseCol = DbSchema::hasColumn($loTable, 'phase');
                                $hasLevelCol = DbSchema::hasColumn($loTable, 'level');

                                return LearningObjective::query()
                                    ->where('subject_id', (int) $subjectId)
                                    ->when(($hasPhaseCol && filled($phase)) || ($hasLevelCol && $level), function (Builder $q) use ($hasPhaseCol, $phase, $hasLevelCol, $level): void {
                                        $q->where(function (Builder $sub) use ($hasPhaseCol, $phase, $hasLevelCol, $level): void {
                                            $applied = false;

                                            if ($hasPhaseCol && filled($phase)) {
                                                $sub->where('phase', $phase);
                                                $applied = true;
                                            }

                                            if ($hasLevelCol && $level) {
                                                $sub->{$applied ? 'orWhere' : 'where'}('level', $level);
                                                $applied = true;
                                            }

                                            if ($applied) {
                                                $sub->orWhere(function (Builder $nullFilter) use ($hasPhaseCol, $hasLevelCol): void {
                                                    if ($hasPhaseCol) {
                                                        $nullFilter->whereNull('phase');
                                                    }
                                                    if ($hasLevelCol) {
                                                        $nullFilter->whereNull('level');
                                                    }
                                                });
                                            }
                                        });
                                    })
                                    ->orderBy('id')
                                    ->get()
                                    ->mapWithKeys(fn (LearningObjective $lo): array => [$lo->id => "{$lo->code} - {$lo->description}"])
                                    ->toArray();
                            })
                            ->afterStateUpdated(fn (Set $set) => $this->loadStudentsData($set))
                            ->disabled(fn (Get $get): bool => ! $get('subject_id')),

                        TextInput::make('type')
                            ->label('Tipe Formatif')
                            ->placeholder('Misal: Formatif 1 / Tugas / Kuis')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set) => $this->loadStudentsData($set))
                            ->required(),

                        TextInput::make('student_id')
                            ->label('Filter ID Siswa')
                            ->placeholder('Contoh: 12')
                            ->numeric()
                            ->live(debounce: 300)
                            ->afterStateUpdated(fn (Set $set) => $this->loadStudentsData($set)),
                    ])->columns(3),
            ])
            ->statePath('data');
    }

    public function loadStudentsData(Set $set): void
    {
        $classId   = $this->data['class_id'] ?? null;
        $loId      = $this->data['learning_objective_id'] ?? null;
        $type      = trim((string) ($this->data['type'] ?? 'Formatif 1'));
        $studentId = filled($this->data['student_id'] ?? null) ? (int) $this->data['student_id'] : null;

        if (blank($classId)) {
            $set('students', []);
            return;
        }

        $formatifTable = (new Formatif())->getTable();
        $hasClassCol = DbSchema::hasColumn($formatifTable, 'class_id');

        $existingRecords = collect();
        if (! blank($loId) && $type !== '') {
            $existingRecords = Formatif::query()
                ->where('learning_objective_id', (int) $loId)
                ->where('type', $type)
                ->when($hasClassCol, fn (Builder $q) => $q->where('class_id', (int) $classId))
                ->get()
                ->keyBy('enrollment_id');
        }

        $students = Enrollment::query()
            ->where('class_id', (int) $classId)
            ->when($studentId, fn (Builder $query) => $query->where('student_id', $studentId))
            ->whereHas('student', function (Builder $query) use ($studentId): void {
                if ($studentId) {
                    $query->where('id', $studentId);
                }
            })
            ->with('student')
            ->orderBy('student_id', 'asc')
            ->get()
            ->map(function ($enrollment) use ($existingRecords): array {
                $existing = $existingRecords->get($enrollment->id);

                return [
                    'enrollment_id' => $enrollment->id,
                    'student_id'    => $enrollment->student?->id ?? $enrollment->student_id,
                    'student_name'  => $enrollment->student?->name ?? 'Siswa',
                    'nis'           => $enrollment->student?->nis ?? '-',
                    'score'         => $existing?->score,
                    'is_achieved'   => $existing ? (string) ((int) $existing->is_achieved) : '1',
                ];
            })
            ->values()
            ->toArray();

        $set('students', $students);
    }

    public function save(): void
    {
        $classId   = $this->data['class_id'] ?? null;
        $subjectId = $this->data['subject_id'] ?? null;
        $loId      = $this->data['learning_objective_id'] ?? null;
        $type      = trim((string) ($this->data['type'] ?? 'Formatif 1'));
        $students  = $this->data['students'] ?? [];

        if (! $loId) {
            Notification::make()
                ->title('Gagal')
                ->body('Pilih Tujuan Pembelajaran terlebih dahulu.')
                ->danger()
                ->send();

            return;
        }

        if ($type === '') {
            Notification::make()
                ->title('Gagal')
                ->body('Tipe Formatif tidak boleh kosong.')
                ->danger()
                ->send();

            return;
        }

        $formatifTable = (new Formatif())->getTable();
        $hasClassCol = DbSchema::hasColumn($formatifTable, 'class_id');
        $hasSubjectCol = DbSchema::hasColumn($formatifTable, 'subject_id');

        $countSaved = 0;

        try {
            DB::beginTransaction();

            foreach ($students as $student) {
                $enrollmentId = $student['enrollment_id'];
                $rawScore     = $student['score'] ?? null;

                if (! is_null($rawScore) && $rawScore !== '') {
                    $numericScore = (float) str_replace(',', '.', (string) $rawScore);

                    if ($numericScore < 0 || $numericScore > 100) {
                        throw new \Exception("Nilai untuk {$student['student_name']} harus berada di antara 0 - 100.");
                    }

                    $attributes = [
                        'enrollment_id'         => $enrollmentId,
                        'learning_objective_id' => (int) $loId,
                        'type'                  => $type,
                    ];

                    if ($hasClassCol && filled($classId)) {
                        $attributes['class_id'] = (int) $classId;
                    }

                    $values = [
                        'score'       => $numericScore,
                        'is_achieved' => (string) ($student['is_achieved'] ?? '1'),
                    ];

                    if ($hasSubjectCol && filled($subjectId)) {
                        $values['subject_id'] = (int) $subjectId;
                    }

                    Formatif::query()->updateOrCreate($attributes, $values);

                    $countSaved++;
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            Notification::make()
                ->title('Error')
                ->body('Gagal menyimpan: ' . $e->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('Berhasil Disimpan')
            ->body("Sebanyak {$countSaved} nilai formatif siswa berhasil dicatat.")
            ->success()
            ->send();
    }

    protected static function currentTeacherId(): ?int
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        return Teacher::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->value('id');
    }

    /**
     * @return array<int|string, string>
     */
    protected static function schoolClassOptions(): array
    {
        $user = Auth::user();
        if (! $user) {
            return [];
        }

        $query = SchoolClass::query()->orderBy('level')->orderBy('name');

        if (! in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
            $teacherId = static::currentTeacherId();
            if (! $teacherId) {
                return [];
            }

            $taughtClassIds = TeacherSubjectClass::query()
                ->where('teacher_id', $teacherId)
                ->pluck('class_id')
                ->filter()
                ->unique()
                ->values();

            $query->where(function (Builder $q) use ($teacherId, $taughtClassIds): void {
                $q->where('teacher_id', $teacherId);
                if ($taughtClassIds->isNotEmpty()) {
                    $q->orWhereIn('id', $taughtClassIds);
                }
            });
        }

        return $query->get()
            ->mapWithKeys(function (SchoolClass $schoolClass): array {
                $phase = static::resolvePhaseFromClass($schoolClass);
                $suffix = $phase ? " — Fase {$phase}" : '';

                return [$schoolClass->id => "{$schoolClass->name}{$suffix}"];
            })
            ->all();
    }

    /**
     * @return array<int|string, string>
     */
    protected static function taughtSubjectOptions(mixed $classId): array
    {
        $user = Auth::user();
        if (! $user) {
            return [];
        }

        $query = Subject::query()->orderBy('order_number')->orderBy('name');

        if (in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
            if (filled($classId)) {
                $query->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($classId): void {
                    $tsc->where('class_id', (int) $classId);
                });
            }

            return $query->pluck('name', 'id')->all();
        }

        $teacherId = static::currentTeacherId();
        if (! $teacherId) {
            return [];
        }

        return $query
            ->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($teacherId, $classId): void {
                $tsc->where('teacher_id', $teacherId);
                if (filled($classId)) {
                    $tsc->where('class_id', (int) $classId);
                }
            })
            ->pluck('name', 'id')
            ->all();
    }

    protected static function resolvePhaseFromClass(?SchoolClass $schoolClass): ?string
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
}
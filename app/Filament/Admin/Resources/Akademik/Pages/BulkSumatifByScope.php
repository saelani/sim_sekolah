<?php

namespace App\Filament\Admin\Resources\Akademik\Pages;

use App\Filament\Admin\Resources\Akademik\SumatifResource;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Sumatif;
use App\Models\SumativeScope;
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

class BulkSumatifByScope extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = SumatifResource::class;

    protected string $view = 'filament.admin.bulk-sumatif-by-scope';

    protected static ?string $title = 'Input Sumatif Massal';

    public ?array $data = [];

    public function getMaxWidth(): MaxWidth | string | null
    {
        return MaxWidth::Full;
    }

    public function mount(): void
    {
        $this->form->fill([
            'class_id'          => null,
            'phase'             => null,
            'subject_id'        => null,
            'sumative_scope_id' => null,
            'type'              => 'SLM',
            'student_id'        => null,
            'students'          => [],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Parameter Asesmen Sumatif')
                    ->description('Pilih Kelas (Fase terisi otomatis), Mata Pelajaran, Scope, dan Tipe Sumatif untuk memuat lembar kerja nilai siswa.')
                    ->schema([
                        // 1. Pilih Kelas (Filter Siswa & Otomatis Fase)
                        Select::make('class_id')
                            ->label('Kelas')
                            ->options(fn (): array => static::schoolClassOptions())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                $set('student_id', null);
                                $set('subject_id', null);
                                $set('sumative_scope_id', null);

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

                        // Fase Otomatis (Terkunci)
                        Select::make('phase')
                            ->label('Fase (Otomatis)')
                            ->options([
                                'A' => 'Fase A (Kelas 1–2)',
                                'B' => 'Fase B (Kelas 3–4)',
                                'C' => 'Fase C (Kelas 5–6)',
                            ])
                            ->disabled()
                            ->dehydrated(),

                        // 2. Pilih Mata Pelajaran
                        Select::make('subject_id')
                            ->label('Mata Pelajaran')
                            ->options(fn (Get $get): array => static::taughtSubjectOptions($get('class_id')))
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('sumative_scope_id', null);
                                $this->loadStudentsData($set);
                            })
                            ->required(),

                        // 3. Pilih Scope / Lingkup Materi (Opsional, misal kosong untuk STS/SAS)
                        Select::make('sumative_scope_id')
                            ->label('Lingkup Materi (Scope)')
                            ->placeholder('Semua / Tanpa Scope (STS/SAS)')
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->live()
                            ->options(function (Get $get): array {
                                $subjectId = $get('subject_id');
                                $classId = $get('class_id');

                                if (! $subjectId) {
                                    return [];
                                }

                                $schoolClass = filled($classId) ? SchoolClass::query()->find($classId) : null;
                                $phase = $get('phase') ?? static::resolvePhaseFromClass($schoolClass);
                                $level = $schoolClass?->level !== null ? (int) $schoolClass->level : null;

                                $scopeModel = new SumativeScope();
                                $scopeTable = $scopeModel->getTable();
                                $hasPhaseCol = DbSchema::hasColumn($scopeTable, 'phase');
                                $hasLevelCol = DbSchema::hasColumn($scopeTable, 'level');

                                $query = SumativeScope::query()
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
                                    ->orderBy('id');

                                return $query->get()
                                    ->mapWithKeys(fn (SumativeScope $scope): array => [(string) $scope->id => $scope->name])
                                    ->toArray();
                            })
                            ->afterStateUpdated(fn (Set $set) => $this->loadStudentsData($set))
                            ->disabled(fn (Get $get): bool => ! $get('subject_id')),

                        // 4. Pilih Tipe Sumatif
                        Select::make('type')
                            ->label('Tipe Sumatif')
                            ->options([
                                'SLM' => 'Sumatif Lingkup Materi (SLM)',
                                'STS' => 'Sumatif Tengah Semester (STS)',
                                'SAS' => 'Sumatif Akhir Semester (SAS)',
                            ])
                            ->default('SLM')
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $this->loadStudentsData($set))
                            ->required(),

                        // 5. Filter Siswa Berdasarkan ID (Opsional)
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
        $subjectId = $this->data['subject_id'] ?? null;
        $scopeId   = filled($this->data['sumative_scope_id'] ?? null) ? $this->data['sumative_scope_id'] : null;
        $type      = $this->data['type'] ?? 'SLM';
        $studentId = filled($this->data['student_id'] ?? null) ? (int) $this->data['student_id'] : null;

        if (blank($classId) || blank($subjectId)) {
            $set('students', []);
            return;
        }

        $sumatifTable = (new Sumatif())->getTable();
        $hasClassCol = DbSchema::hasColumn($sumatifTable, 'class_id');

        $existingScores = Sumatif::query()
            ->where('subject_id', (int) $subjectId)
            ->where('type', $type)
            ->when($hasClassCol, fn (Builder $query) => $query->where('class_id', (int) $classId))
            ->when(
                $scopeId,
                fn (Builder $query) => $query->where('sumative_scope_id', $scopeId),
                fn (Builder $query) => $query->whereNull('sumative_scope_id')
            )
            ->get()
            ->keyBy('enrollment_id');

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
            ->map(function ($enrollment) use ($existingScores): array {
                $existing = $existingScores->get($enrollment->id);

                return [
                    'enrollment_id' => $enrollment->id,
                    'student_id'    => $enrollment->student?->id ?? $enrollment->student_id,
                    'student_name'  => $enrollment->student?->name ?? 'Siswa',
                    'nis'           => $enrollment->student?->nis ?? '-',
                    'score'         => $existing?->score,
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
        $scopeId   = filled($this->data['sumative_scope_id'] ?? null) ? $this->data['sumative_scope_id'] : null;
        $type      = $this->data['type'] ?? 'SLM';
        $students  = $this->data['students'] ?? [];

        if (! $subjectId) {
            Notification::make()
                ->title('Gagal')
                ->body('Pilih Mata Pelajaran terlebih dahulu.')
                ->danger()
                ->send();

            return;
        }

        $sumatifTable = (new Sumatif())->getTable();
        $hasClassCol = DbSchema::hasColumn($sumatifTable, 'class_id');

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
                        'enrollment_id'     => $enrollmentId,
                        'subject_id'        => (int) $subjectId,
                        'sumative_scope_id' => $scopeId,
                        'type'              => $type,
                    ];

                    $values = [
                        'score' => $numericScore,
                    ];

                    if ($hasClassCol && filled($classId)) {
                        $attributes['class_id'] = (int) $classId;
                    }

                    Sumatif::query()->updateOrCreate($attributes, $values);

                    $countSaved++;
                } else {
                    Sumatif::query()
                        ->where('enrollment_id', $enrollmentId)
                        ->where('subject_id', (int) $subjectId)
                        ->where('type', $type)
                        ->when($hasClassCol && filled($classId), fn (Builder $query) => $query->where('class_id', (int) $classId))
                        ->when(
                            $scopeId,
                            fn (Builder $query) => $query->where('sumative_scope_id', $scopeId),
                            fn (Builder $query) => $query->whereNull('sumative_scope_id')
                        )
                        ->delete();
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
            ->body("Sebanyak {$countSaved} nilai sumatif siswa berhasil dicatat.")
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
<?php

namespace App\Filament\Admin\Resources\Akademik\Pages;
namespace App\Filament\Admin\Resources\Akademik\Pages;

use App\Filament\Admin\Resources\Akademik\SumatifResource;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\SumativeScope;
use App\Models\Sumatif;
use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use Filament\Forms\Components\Select;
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

class BulkSumativeScore extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.admin.bulk-sumative-score';

    protected static ?string $title = 'Input Nilai Sumatif Massal';

    // protected static string $resource = SumativeScopeResource::class;
    protected static string $resource = SumatifResource::class;


    public ?array $data = [];

    public array $sumativeScopes = [];

    public function getMaxWidth(): MaxWidth | string | null
    {
        return MaxWidth::Full;
    }

    public function mount(): void
    {
        $this->form->fill([
            'class_id'   => null,
            'phase'      => null,
            'subject_id' => null,
            'semester'   => null,
            'type'       => 'lingkup_materi',
            'students'   => [],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Filter Parameter Nilai Sumatif')
                    ->description('Pilih Kelas (Fase terisi otomatis), Mata Pelajaran, dan Semester untuk memuat lembar kerja nilai.')
                    ->schema([
                        Select::make('class_id')
                            ->label('Kelas (Untuk Daftar Siswa)')
                            ->options(fn (): array => static::schoolClassOptions())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                $set('subject_id', null);

                                $schoolClass = filled($state) ? SchoolClass::query()->find($state) : null;
                                $set('phase', static::resolvePhaseFromClass($schoolClass));

                                $this->loadMatrixData($set);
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
                            ->afterStateUpdated(fn (Set $set) => $this->loadMatrixData($set))
                            ->required(),

                        Select::make('semester')
                            ->label('Semester')
                            ->options([
                                '1' => 'Semester 1 (Ganjil)',
                                '2' => 'Semester 2 (Genap)',
                            ])
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $this->loadMatrixData($set))
                            ->required(),

                        Select::make('type')
                            ->label('Tipe Sumatif')
                            ->options([
                                'SLM' => 'Sumatif Lingkup Materi (SLM)',
                                'STS' => 'Sumatif Tengah Semester (STS)',
                                'SAS' => 'Sumatif Akhir Semester (SAS)',
                            ])
                            ->default('SLM')
                            ->required(),
                    ])->columns(5),
            ])
            ->statePath('data');
    }

    public function loadMatrixData(Set $set): void
    {
        $classId   = $this->data['class_id'] ?? null;
        $subjectId = $this->data['subject_id'] ?? null;
        $semester  = $this->data['semester'] ?? null;

        $schoolClass = filled($classId) ? SchoolClass::query()->find($classId) : null;
        $phase = $this->data['phase'] ?? static::resolvePhaseFromClass($schoolClass);

        if (blank($subjectId) || blank($phase) || blank($semester)) {
            $this->sumativeScopes = [];
            $set('students', []);
            return;
        }

        // 1. Ambil daftar Lingkup Materi berdasarkan Subject, Phase, dan Semester
        $scopes = SumativeScope::query()
            ->where('subject_id', (int) $subjectId)
            ->where('phase', $phase)
            ->where('semester', $semester)
            ->orderBy('id')
            ->get();

        $this->sumativeScopes = $scopes->pluck('name', 'id')->toArray();

        if ($scopes->isEmpty() || blank($classId)) {
            $set('students', []);
            return;
        }

        $sumatifTable = (new Sumatif())->getTable();
        $hasClassCol = DbSchema::hasColumn($sumatifTable, 'class_id');

        $existingScores = Sumatif::query()
            ->where('subject_id', (int) $subjectId)
            ->whereIn('sumative_scope_id', $scopes->pluck('id'))
            ->when($hasClassCol, fn (Builder $q) => $q->where('class_id', (int) $classId))
            ->get()
            ->groupBy('enrollment_id');

        // 2. Ambil daftar siswa berdasarkan kelas yang dipilih
        $students = Enrollment::query()
            ->where('class_id', (int) $classId)
            ->with('student')
            ->get()
            ->sortBy(fn ($enrollment): string => $enrollment->student?->name ?? '')
            ->map(function ($enrollment) use ($scopes, $existingScores): array {
                $studentScores = ($existingScores->get($enrollment->id) ?? collect())
                    ->keyBy('sumative_scope_id');

                $row = [
                    'enrollment_id' => $enrollment->id,
                    'student_name'  => $enrollment->student?->name ?? 'Siswa',
                    'nis'           => $enrollment->student?->nis ?? '-',
                    'scores'        => [],
                ];

                foreach ($scopes as $scope) {
                    $row['scores'][$scope->id] = $studentScores->get($scope->id)?->score;
                }

                return $row;
            })
            ->values()
            ->toArray();

        $set('students', $students);
    }

    public function save(): void
    {
        $formData  = $this->form->getState();
        $students  = $this->data['students'] ?? [];
        $classId   = $formData['class_id'] ?? null;
        $subjectId = $formData['subject_id'] ?? null;
        $type      = $formData['type'] ?? 'lingkup_materi';

        if (! $subjectId) {
            Notification::make()->title('Error')->body('Mata pelajaran harus dipilih.')->danger()->send();
            return;
        }

        $sumatifModel = new Sumatif();
        $sumatifTable = $sumatifModel->getTable();
        $hasClassCol = DbSchema::hasColumn($sumatifTable, 'class_id');
        $hasTypeCol = DbSchema::hasColumn($sumatifTable, 'type');

        try {
            DB::beginTransaction();

            foreach ($students as $student) {
                $enrollmentId = $student['enrollment_id'];
                $scores       = $student['scores'] ?? [];

                foreach ($scores as $scopeId => $scoreValue) {
                    if (! is_null($scoreValue) && $scoreValue !== '') {
                        $numericScore = (float) str_replace(',', '.', (string) $scoreValue);

                        if ($numericScore < 0 || $numericScore > 100) {
                            throw new \Exception("Nilai untuk {$student['student_name']} harus berada di antara 0 - 100.");
                        }

                        $attributes = [
                            'enrollment_id'     => $enrollmentId,
                            'subject_id'        => (int) $subjectId,
                            'sumative_scope_id' => $scopeId,
                        ];

                        if ($hasClassCol && filled($classId)) {
                            $attributes['class_id'] = (int) $classId;
                        }

                        $values = [
                            'score' => $numericScore,
                        ];

                        if ($hasTypeCol) {
                            $values['type'] = $type;
                        }

                        Sumatif::query()->updateOrCreate($attributes, $values);
                    } else {
                        Sumatif::query()
                            ->where('enrollment_id', $enrollmentId)
                            ->where('subject_id', (int) $subjectId)
                            ->where('sumative_scope_id', $scopeId)
                            ->when($hasClassCol && filled($classId), fn (Builder $q) => $q->where('class_id', (int) $classId))
                            ->delete();
                    }
                }
            }

            DB::commit();

            Notification::make()
                ->title('Berhasil Disimpan')
                ->body('Seluruh nilai sumatif berhasil diperbarui ke database.')
                ->success()
                ->send();
        } catch (\Throwable $e) {
            DB::rollBack();
            Notification::make()
                ->title('Gagal Menyimpan')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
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
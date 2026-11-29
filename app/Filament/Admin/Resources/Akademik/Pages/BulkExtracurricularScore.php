<?php

namespace App\Filament\Admin\Resources\Akademik\Pages;

use App\Filament\Admin\Resources\Akademik\ExtracurricularScoreResource;
use App\Models\Enrollment;
use App\Models\ExtracurricularScore;
use App\Models\GradeExtracurricular;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class BulkExtracurricularScore extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = ExtracurricularScoreResource::class;

    protected string $view = 'filament.admin.bulk-extracurricular-score';

    protected static ?string $title = 'Input Nilai Ekstrakurikuler Massal';

    public ?array $data = [];

    public string $extracurricularName = '';

    public function getMaxWidth(): MaxWidth | string | null
    {
        return MaxWidth::Full;
    }

    public function mount(): void
    {
        $this->form->fill([
            'class_id'                 => null,
            'phase'                    => null,
            'grade_extracurricular_id' => null,
            'students'                 => [],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Parameter Ekstrakurikuler')
                    ->description('Pilih Kelas (Fase terisi otomatis) dan Kegiatan Ekstrakurikuler untuk memuat lembar kerja nilai siswa.')
                    ->schema([
                        Select::make('class_id')
                            ->label('Kelas')
                            ->options(fn (): array => static::schoolClassOptions())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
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

                        Select::make('grade_extracurricular_id')
                            ->label('Kegiatan Ekstrakurikuler')
                            ->options(fn (): array => static::extracurricularOptions())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $this->loadStudentsData($set))
                            ->required(),
                    ])->columns(3),
            ])
            ->statePath('data');
    }

    public function loadStudentsData(Set $set): void
    {
        $classId           = $this->data['class_id'] ?? null;
        $extracurricularId = $this->data['grade_extracurricular_id'] ?? null;

        $this->extracurricularName = $extracurricularId
            ? (GradeExtracurricular::query()->find($extracurricularId)?->name ?? '')
            : '';

        if (blank($classId) || blank($extracurricularId)) {
            $set('students', []);
            return;
        }

        $scoreModel = new ExtracurricularScore();
        $scoreTable = $scoreModel->getTable();
        $hasClassCol = DbSchema::hasColumn($scoreTable, 'class_id');

        $existingScores = ExtracurricularScore::query()
            ->where('extracurricular_id', (int) $extracurricularId)
            ->when($hasClassCol, fn (Builder $q) => $q->where('class_id', (int) $classId))
            ->get()
            ->keyBy('enrollment_id');

        $students = Enrollment::query()
            ->where('class_id', (int) $classId)
            ->with('student')
            ->get()
            ->sortBy(fn ($enrollment): string => $enrollment->student?->name ?? '')
            ->map(function ($enrollment) use ($existingScores): array {
                $existing = $existingScores->get($enrollment->id);

                return [
                    'enrollment_id' => $enrollment->id,
                    'student_name'  => $enrollment->student?->name ?? 'Siswa',
                    'nis'           => $enrollment->student?->nis ?? '-',
                    'grade'         => $existing?->grade,
                    'description'   => $existing?->description,
                ];
            })
            ->values()
            ->toArray();

        $set('students', $students);
    }

    public function save(): void
    {
        $classId           = $this->data['class_id'] ?? null;
        $extracurricularId = $this->data['grade_extracurricular_id'] ?? null;
        $students          = $this->data['students'] ?? [];

        if (! $extracurricularId) {
            Notification::make()
                ->title('Gagal')
                ->body('Pilih Kegiatan Ekstrakurikuler terlebih dahulu.')
                ->danger()
                ->send();

            return;
        }

        $scoreModel = new ExtracurricularScore();
        $scoreTable = $scoreModel->getTable();
        $hasClassCol = DbSchema::hasColumn($scoreTable, 'class_id');

        $countSaved = 0;

        try {
            DB::beginTransaction();

            foreach ($students as $student) {
                $enrollmentId = $student['enrollment_id'];
                $grade        = isset($student['grade']) && $student['grade'] !== '' ? strtoupper(trim((string) $student['grade'])) : null;
                $description  = isset($student['description']) && trim((string) $student['description']) !== '' ? trim((string) $student['description']) : null;

                if (! is_null($grade) && ! in_array($grade, ['A', 'B', 'C', 'D'], true)) {
                    throw new \Exception("Predikat untuk {$student['student_name']} harus berupa A, B, C, atau D.");
                }

                if (! is_null($grade) || ! is_null($description)) {
                    $attributes = [
                        'enrollment_id'     => $enrollmentId,
                        'extracurricular_id' => (int) $extracurricularId,
                    ];

                    if ($hasClassCol && filled($classId)) {
                        $attributes['class_id'] = (int) $classId;
                    }

                    ExtracurricularScore::query()->updateOrCreate(
                        $attributes,
                        [
                            'grade'       => $grade,
                            'description' => $description,
                        ]
                    );

                    $countSaved++;
                } else {
                    ExtracurricularScore::query()
                        ->where('enrollment_id', $enrollmentId)
                        ->where('extracurricular_id', (int) $extracurricularId)
                        ->when($hasClassCol && filled($classId), fn (Builder $q) => $q->where('class_id', (int) $classId))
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
            ->body("Sebanyak {$countSaved} data nilai ekstrakurikuler siswa berhasil diperbarui.")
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

    protected static function isAdminOrHeadmaster(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if ((bool) ($user->is_admin ?? false)) {
            return true;
        }

        $role = strtolower((string) ($user->role ?? $user->role_type ?? ''));

        return in_array($role, ['admin', 'headmaster', 'super_admin'], true);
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

        if (! static::isAdminOrHeadmaster()) {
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
    protected static function extracurricularOptions(): array
    {
        $user = Auth::user();
        if (! $user) {
            return [];
        }

        $model = new GradeExtracurricular();
        $table = $model->getTable();
        $hasTeacherCol = DbSchema::hasColumn($table, 'teacher_id');
        $hasUserCol = DbSchema::hasColumn($table, 'user_id');

        $query = GradeExtracurricular::query()->orderBy('id');

        if (! static::isAdminOrHeadmaster() && ($hasTeacherCol || $hasUserCol)) {
            $teacherId = static::currentTeacherId();

            $query->where(function (Builder $q) use ($user, $teacherId, $hasTeacherCol, $hasUserCol): void {
                $applied = false;

                if ($hasUserCol) {
                    $q->where('user_id', $user->id);
                    $applied = true;
                }

                if ($hasTeacherCol && $teacherId) {
                    $q->{$applied ? 'orWhere' : 'where'}('teacher_id', $teacherId);
                }
            });
        }

        return $query->pluck('name', 'id')->all();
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
<?php

namespace App\Filament\Admin\Resources\AcademicCalendars\Pages;

use App\Filament\Admin\Resources\AcademicCalendars\AcademicCalendarResource;
use App\Models\AcademicCalendar;
use App\Models\LearningObjective;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as DbSchema;



class GenerateAcademicCalendar extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = AcademicCalendarResource::class;


    protected string $view = 'filament.admin.resources.generate-academic-calendar';

    protected static ?string $title = 'Generate Otomatis Kalender KBM';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'class_room_id' => null,
            'phase' => null,
            'subject_id' => null,
            'semester' => '1',
            'year' => (int) date('Y'),
            'total_weeks' => 20,
            'schedules' => [
                ['day_name' => 'wednesday'],
            ],
            'off_weeks' => [],
        ]);
    }

    public function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Section::make('Parameter Generate')
                    ->schema([
                        Grid::make(3)->schema([
                            Forms\Components\Select::make('class_room_id')
                                ->label('Kelas')
                                ->options(fn (): array => static::schoolClassOptions())
                                ->live()
                                ->afterStateUpdated(function ($state, Set $set): void {
                                    $set('subject_id', null);

                                    if (blank($state)) {
                                        $set('phase', null);
                                        return;
                                    }

                                    $schoolClass = SchoolClass::query()->find($state);
                                    $set('phase', static::resolvePhaseFromClass($schoolClass));
                                })
                                ->afterStateHydrated(function ($state, Set $set): void {
                                    if (blank($state)) {
                                        $set('phase', null);
                                        return;
                                    }

                                    $schoolClass = SchoolClass::query()->find($state);
                                    $set('phase', static::resolvePhaseFromClass($schoolClass));
                                })
                                ->required()
                                ->searchable()
                                ->preload(),

                            Forms\Components\Select::make('phase')
                                ->label('Fase (Otomatis)')
                                ->options([
                                    'A' => 'Fase A (Kelas 1–2)',
                                    'B' => 'Fase B (Kelas 3–4)',
                                    'C' => 'Fase C (Kelas 5–6)',
                                ])
                                ->disabled()
                                ->dehydrated(),

                            Forms\Components\Select::make('subject_id')
                                ->label('Mata Pelajaran')
                                ->options(fn (Get $get): array => static::taughtSubjectOptions($get('class_room_id')))
                                ->required()
                                ->searchable()
                                ->preload(),
                        ]),

                        Grid::make(3)->schema([
                            Forms\Components\Select::make('semester')
                                ->label('Semester')
                                ->options([
                                    '1' => 'Semester 1 (Ganjil: Jul–Des)',
                                    '2' => 'Semester 2 (Genap: Jan–Jun)',
                                ])
                                ->required()
                                ->live(),

                            Forms\Components\TextInput::make('year')
                                ->label('Tahun Ajaran Mulai')
                                ->numeric()
                                ->required()
                                ->live(onBlur: true),

                            Forms\Components\TextInput::make('total_weeks')
                                ->label('Total Minggu')
                                ->numeric()
                                ->default(20)
                                ->required()
                                ->live(onBlur: true),
                        ]),

                        Forms\Components\Repeater::make('schedules')
                            ->label('Jadwal Hari KBM Mingguan')
                            ->schema([
                                Forms\Components\Select::make('day_name')
                                    ->label('Hari')
                                    ->options([
                                        'monday' => 'Senin',
                                        'tuesday' => 'Selasa',
                                        'wednesday' => 'Rabu',
                                        'thursday' => 'Kamis',
                                        'friday' => 'Jumat',
                                        'saturday' => 'Sabtu',
                                    ])
                                    ->required(),
                            ])
                            ->columns(1)
                            ->required(),

                        Forms\Components\CheckboxList::make('off_weeks')
                            ->label('Pilih Minggu Libur / Non-KBM')
                            ->helperText('Ceklis minggu yang libur/ujian agar jadwal KBM dilewati pada minggu tersebut.')
                            ->options(function (Get $get): array {
                                $semester = (string) ($get('semester') ?? '1');
                                $year = (int) ($get('year') ?: date('Y'));
                                $totalWeeks = (int) ($get('total_weeks') ?: 20);

                                if ($year <= 1900 || $totalWeeks <= 0) {
                                    return [];
                                }

                                try {
                                    $startDate = $semester === '1'
                                        ? Carbon::createFromDate($year, 7, 1)->startOfWeek(Carbon::MONDAY)
                                        : Carbon::createFromDate($year + 1, 1, 1)->startOfWeek(Carbon::MONDAY);
                                } catch (\Throwable) {
                                    return [];
                                }

                                $monthNames = [
                                    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                                    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                                    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
                                ];

                                $options = [];

                                for ($w = 1; $w <= $totalWeeks; $w++) {
                                    $weekStart = $startDate->copy()->addWeeks($w - 1);
                                    $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SATURDAY);

                                    $monthNum = (int) $weekStart->format('n');
                                    $monthName = $monthNames[$monthNum] ?? $weekStart->format('F');
                                    $weekOfMonth = (int) ceil($weekStart->day / 7);

                                    $options[$w] = "Minggu {$weekOfMonth} {$monthName} ({$weekStart->format('d M')} - {$weekEnd->format('d M Y')})";
                                }

                                return $options;
                            })
                            ->columns(2)
                            ->bulkToggleable(),
                    ]),
            ])
            ->statePath('data');
    }

    public function generateAction(): Action
    {
        return Action::make('generate')
            ->label('Generate Kalender')
            ->color('primary')
            ->requiresConfirmation()
            ->modalTitle('Peringatan: Hapus Data Lama?')
            ->modalDescription('Proses ini akan MENGHAPUS SEMUA data Kalender KBM yang sudah ada untuk Kelas dan Mata Pelajaran ini di rentang semester tersebut, lalu menggantinya dengan jadwal baru. Apakah Anda yakin?')
            ->modalSubmitActionLabel('Ya, Hapus & Generate')
            ->action(fn () => $this->submit());
    }

    public function submit(): void
    {
        $data = $this->form->getState();

        $classId = (int) $data['class_room_id'];
        $subjectId = (int) $data['subject_id'];
        $semester = (string) $data['semester'];
        $year = (int) $data['year'];
        $totalWeeks = (int) $data['total_weeks'];
        $offWeeks = array_map('intval', $data['off_weeks'] ?? []);
        $userSchedules = $data['schedules'] ?? [];

        $schoolClass = SchoolClass::query()->find($classId);
        $phase = $data['phase'] ?? static::resolvePhaseFromClass($schoolClass);
        $level = $schoolClass?->level !== null ? (int) $schoolClass->level : null;

        $startDate = $semester === '1'
            ? Carbon::createFromDate($year, 7, 1)->startOfWeek(Carbon::MONDAY)
            : Carbon::createFromDate($year + 1, 1, 1)->startOfWeek(Carbon::MONDAY);

        $endDate = $startDate->copy()->addWeeks($totalWeeks)->endOfWeek(Carbon::SUNDAY);

        $learningObjectives = LearningObjective::query()
            ->where('subject_id', $subjectId)
            ->when($semester, fn (Builder $q) => $q->where(function (Builder $sub) use ($semester): void {
                $sub->where('semester', $semester)
                    ->orWhereNull('semester');
            }))
            ->when($level, fn (Builder $q) => $q->where(function (Builder $sub) use ($level, $phase): void {
                $sub->where('level', $level)
                    ->when($phase, fn (Builder $p) => $p->orWhere('phase', $phase));
            }))
            ->orderBy('id', 'asc')
            ->get();

        if ($learningObjectives->isEmpty()) {
            $learningObjectives = LearningObjective::query()
                ->where('subject_id', $subjectId)
                ->orderBy('id', 'asc')
                ->get();
        }

        if ($learningObjectives->isEmpty()) {
            Notification::make()
                ->title('Gagal')
                ->body('Tujuan Pembelajaran (TP) untuk mata pelajaran ini belum diisi.')
                ->danger()
                ->send();

            return;
        }

        $calendarTable = (new AcademicCalendar())->getTable();
        $classColumn = DbSchema::hasColumn($calendarTable, 'class_id')
            ? 'class_id'
            : 'class_room_id';

        AcademicCalendar::query()
            ->where($classColumn, $classId)
            ->where('subject_id', $subjectId)
            ->where('activity_type', 'kbm')
            ->whereBetween('start_date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->delete();

        $totalTp = $learningObjectives->count();
        $weeksPerTp = max(1, (int) ceil($totalWeeks / $totalTp));
        $createdCount = 0;

        $dayMap = [
            'monday' => 1,
            'tuesday' => 2,
            'wednesday' => 3,
            'thursday' => 4,
            'friday' => 5,
            'saturday' => 6,
        ];

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        for ($week = 1; $week <= $totalWeeks; $week++) {
            if (in_array($week, $offWeeks, true)) {
                continue;
            }

            $currentWeekStart = $startDate->copy()->addWeeks($week - 1);

            $monthNum = (int) $currentWeekStart->format('n');
            $monthName = $monthNames[$monthNum] ?? $currentWeekStart->format('F');
            $weekOfMonth = (int) ceil($currentWeekStart->day / 7);

            $weekLabel = "Minggu {$weekOfMonth} {$monthName}";

            foreach ($userSchedules as $sched) {
                $tpIndex = (int) floor(($week - 1) / $weeksPerTp);
                if ($tpIndex >= $totalTp) {
                    $tpIndex = $totalTp - 1;
                }

                $dayName = strtolower((string) ($sched['day_name'] ?? ''));
                if (! isset($dayMap[$dayName])) {
                    continue;
                }

                $targetDayNum = $dayMap[$dayName];
                $eventDate = $currentWeekStart->copy()->addDays($targetDayNum - 1);
                $currentTp = $learningObjectives[$tpIndex];

                $tpText = $currentTp->description ?? 'KBM Harian';
                $codeText = filled($currentTp->code ?? null) ? "{$currentTp->code} - " : '';

                AcademicCalendar::query()->create([
                    $classColumn => $classId,
                    'subject_id' => $subjectId,
                    'activity_type' => 'kbm',
                    'learning_objective_id' => $currentTp->id,
                    'start_date' => $eventDate->format('Y-m-d'),
                    'end_date' => $eventDate->format('Y-m-d'),
                    'title' => "[{$weekLabel}] KBM: {$codeText}{$tpText}",
                    'notes' => '',
                ]);

                $createdCount++;
            }
        }

        Notification::make()
            ->title('Berhasil')
            ->body("Data lama telah dibersihkan dan berhasil membuat {$createdCount} agenda KBM baru.")
            ->success()
            ->send();

        $this->redirect(AcademicCalendarResource::getUrl('index'));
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
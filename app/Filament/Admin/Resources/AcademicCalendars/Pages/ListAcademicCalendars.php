<?php

namespace App\Filament\Admin\Resources\AcademicCalendars\Pages;

use App\Filament\Admin\Resources\AcademicCalendars\AcademicCalendarResource;
use App\Models\AcademicCalendar;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use Filament\Actions;
use Filament\Actions\CreateAction;
use Filament\Forms;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ListAcademicCalendars extends ListRecords
{
    protected static string $resource = AcademicCalendarResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),

            Actions\Action::make('goToGenerate')
                ->label('Generate Kalender')
                ->icon('heroicon-o-sparkles')
                ->color('warning')
                ->url(function (): string {
                    $pages = AcademicCalendarResource::getPages();

                    if (isset($pages['generate'])) {
                        return AcademicCalendarResource::getUrl('generate');
                    }

                    return AcademicCalendarResource::getUrl('index');
                }),

            // Tombol Cetak Jadwal Mingguan
            Actions\Action::make('printWeeklyPdf')
                ->label('Cetak Jadwal Mingguan')
                ->icon('heroicon-o-calendar')
                ->color('info')
                ->form([
                    Forms\Components\Select::make('class_id')
                        ->label('Kelas')
                        ->options(fn (): array => static::calendarClassOptions())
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
                        ->searchable()
                        ->preload()
                        ->required(),

                    Forms\Components\Select::make('phase')
                        ->label('Fase (Otomatis)')
                        ->options([
                            'A' => 'Fase A (Kelas 1–2)',
                            'B' => 'Fase B (Kelas 3–4)',
                            'C' => 'Fase C (Kelas 5–6)',
                        ])
                        ->disabled()
                        ->dehydrated(),

                    Forms\Components\DatePicker::make('start_date')
                        ->label('Tanggal Mulai (Pekan Ini)')
                        ->default(now()->startOfWeek())
                        ->required(),

                    Forms\Components\DatePicker::make('end_date')
                        ->label('Tanggal Selesai (Pekan Ini)')
                        ->default(now()->endOfWeek())
                        ->required(),

                    Forms\Components\Select::make('subject_id')
                        ->label('Mata Pelajaran (Opsional)')
                        ->options(fn (Get $get): array => static::taughtSubjectOptions($get('class_id')))
                        ->placeholder('Semua Mata Pelajaran')
                        ->searchable()
                        ->preload()
                        ->nullable(),
                ])
                ->action(function (array $data) {
                    $schoolClass = ! empty($data['class_id'])
                        ? SchoolClass::query()->find($data['class_id'])
                        : null;
                    $phase = $data['phase'] ?? static::resolvePhaseFromClass($schoolClass);

                    $url = route('academic-calendar.weekly-preview', [
                        'class_id'   => $data['class_id'],
                        'phase'      => $phase,
                        'start_date' => $data['start_date'],
                        'end_date'   => $data['end_date'],
                        'subject_id' => $data['subject_id'] ?? null,
                    ]);

                    return $this->js("window.open('{$url}', '_blank');");
                }),

            // Tombol Cetak Pemetaan Kalender Semester
            Actions\Action::make('printCalendarPdf')
                ->label('Cetak Pemetaan Kalender')
                ->icon('heroicon-o-printer')
                ->color('success')
                ->form([
                    Forms\Components\Select::make('class_id')
                        ->label('Kelas')
                        ->options(fn (): array => static::calendarClassOptions())
                        ->live()
                        ->afterStateUpdated(function ($state, Set $set): void {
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
                        ->searchable()
                        ->preload()
                        ->required(),

                    Forms\Components\Select::make('phase')
                        ->label('Fase (Otomatis)')
                        ->options([
                            'A' => 'Fase A (Kelas 1–2)',
                            'B' => 'Fase B (Kelas 3–4)',
                            'C' => 'Fase C (Kelas 5–6)',
                        ])
                        ->disabled()
                        ->dehydrated(),

                    Grid::make(2)->schema([
                        Forms\Components\Select::make('semester')
                            ->label('Semester')
                            ->options([
                                '1' => 'Semester 1 (Ganjil)',
                                '2' => 'Semester 2 (Genap)',
                            ])
                            ->required(),

                        Forms\Components\TextInput::make('year')
                            ->label('Tahun Ajaran / Kalender')
                            ->numeric()
                            ->default((int) date('Y'))
                            ->required(),
                    ]),
                ])
                ->action(function (array $data) {
                    $schoolClass = ! empty($data['class_id'])
                        ? SchoolClass::query()->find($data['class_id'])
                        : null;
                    $phase = $data['phase'] ?? static::resolvePhaseFromClass($schoolClass);

                    $url = route('academic-calendar.preview', [
                        'class_id' => $data['class_id'],
                        'phase'    => $phase,
                        'semester' => $data['semester'],
                        'year'     => $data['year'],
                    ]);

                    return $this->js("window.open('{$url}', '_blank');");
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [];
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
    protected static function calendarClassOptions(): array
    {
        $user = Auth::user();
        if (! $user) {
            return [];
        }

        $calendarModel = new AcademicCalendar();
        $calendarTable = $calendarModel->getTable();
        $classColumn = \Illuminate\Support\Facades\Schema::hasColumn($calendarTable, 'class_id')
            ? 'class_id'
            : 'class_room_id';

        $classIds = AcademicCalendar::query()
            ->whereNotNull($classColumn)
            ->distinct()
            ->pluck($classColumn);

        $query = SchoolClass::query()
            ->whereIn('id', $classIds)
            ->orderBy('level')
            ->orderBy('name');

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
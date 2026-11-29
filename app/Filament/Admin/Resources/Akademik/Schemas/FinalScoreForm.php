<?php

namespace App\Filament\Admin\Resources\Akademik\Schemas;

use App\Models\Enrollment;
use App\Models\Teacher;
use Filament\Forms;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class FinalScoreForm
{
    public static function configure(Schema $form): Schema
    {
        return $form
            ->schema([
                Forms\Components\Select::make('enrollment_id')
                    ->label('Siswa / Kelas')
                    ->relationship(
                        name: 'enrollment',
                        titleAttribute: 'id',
                        modifyQueryUsing: function (Builder $query): Builder {
                            $query->with(['student', 'schoolClass']);

                            $teacherId = static::currentTeacherId();
                            if (! $teacherId) {
                                return $query->whereRaw('1 = 0');
                            }

                            return $query->whereHas('schoolClass', function (Builder $classQuery) use ($teacherId): void {
                                $classQuery->where('teacher_id', $teacherId)
                                    ->orWhereHas('teacherSubjectClasses', function (Builder $tsc) use ($teacherId): void {
                                        $tsc->where('teacher_id', $teacherId);
                                    });
                            });
                        }
                    )
                    ->getOptionLabelFromRecordUsing(function (Enrollment $record): string {
                        $studentName = $record->student?->name ?? "Siswa #{$record->student_id}";
                        $className = $record->schoolClass?->name ?? '-';
                        $phase = static::resolvePhaseFromEnrollment($record);
                        $phaseText = $phase ? " — Fase {$phase}" : '';

                        return "{$studentName} ({$className}{$phaseText})";
                    })
                    ->live()
                    ->afterStateHydrated(function ($state, Set $set): void {
                        if (blank($state)) {
                            $set('phase', null);
                            return;
                        }

                        $enrollment = Enrollment::query()->with('schoolClass')->find($state);
                        $set('phase', static::resolvePhaseFromEnrollment($enrollment));
                    })
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $set('subject_id', null);

                        if (blank($state)) {
                            $set('phase', null);
                            return;
                        }

                        $enrollment = Enrollment::query()->with('schoolClass')->find($state);
                        $set('phase', static::resolvePhaseFromEnrollment($enrollment));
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
                    ->dehydrated(false),

                Forms\Components\Select::make('subject_id')
                    ->label('Mata Pelajaran')
                    ->relationship(
                        name: 'subject',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query, Get $get): Builder {
                            $teacherId = static::currentTeacherId();
                            if (! $teacherId) {
                                return $query->whereRaw('1 = 0');
                            }

                            $enrollmentId = $get('enrollment_id') ? (int) $get('enrollment_id') : null;
                            $enrollment = $enrollmentId
                                ? Enrollment::query()->with('schoolClass')->find($enrollmentId)
                                : null;

                            $classId = $enrollment?->class_id ? (int) $enrollment->class_id : null;
                            $phase = $get('phase') ?: static::resolvePhaseFromEnrollment($enrollment);

                            $query->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($teacherId, $classId): void {
                                $tsc->where('teacher_id', $teacherId);

                                if ($classId) {
                                    $tsc->where('class_id', $classId);
                                }
                            });

                            if ($phase) {
                                $phaseUpper = strtoupper((string) $phase);
                                $levels = static::levelsForPhase($phaseUpper);

                                $query->whereHas('teacherSubjectClasses.schoolClass', function (Builder $classQuery) use ($phaseUpper, $levels): void {
                                    if (! empty($levels)) {
                                        $classQuery->where(function (Builder $q) use ($phaseUpper, $levels): void {
                                            $q->whereIn('level', $levels)
                                                ->orWhere('phase', $phaseUpper);
                                        });
                                    } else {
                                        $classQuery->where('phase', $phaseUpper);
                                    }
                                });
                            }

                            return $query->orderBy('order_number')->orderBy('name');
                        }
                    )
                    ->searchable()
                    ->preload()
                    ->required(),

                Forms\Components\TextInput::make('formative_avg')
                    ->numeric()
                    ->step(0.01)
                    ->minValue(0)
                    ->maxValue(100)
                    ->default(0)
                    ->required()
                    ->label('Rata-rata Formatif'),

                Forms\Components\TextInput::make('sumative_slm_avg')
                    ->numeric()
                    ->step(0.01)
                    ->minValue(0)
                    ->maxValue(100)
                    ->default(0)
                    ->required()
                    ->label('Rata-rata Sumatif Lingkup Materi'),

                Forms\Components\TextInput::make('sumative_sas')
                    ->numeric()
                    ->step(0.01)
                    ->minValue(0)
                    ->maxValue(100)
                    ->default(0)
                    ->required()
                    ->label('Nilai SAS / PAT'),

                Forms\Components\TextInput::make('final_score')
                    ->numeric()
                    ->step(0.01)
                    ->minValue(0)
                    ->maxValue(100)
                    ->default(0)
                    ->required()
                    ->label('Nilai Akhir Rapor'),

                Forms\Components\Textarea::make('highest_achieved_description')
                    ->rows(3)
                    ->required()
                    ->columnSpanFull()
                    ->label('Deskripsi Kompetensi Tertinggi (Sangat Dikuasai)'),

                Forms\Components\Textarea::make('lowest_achieved_description')
                    ->rows(3)
                    ->required()
                    ->columnSpanFull()
                    ->label('Deskripsi Kompetensi Perlu Peningkatan'),
            ]);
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

    protected static function resolvePhaseFromEnrollment(?Enrollment $enrollment): ?string
    {
        $schoolClass = $enrollment?->schoolClass;
        if (! $schoolClass) {
            return null;
        }

        $level = (int) ($schoolClass->level ?? 0);

        return match ($level) {
            1, 2 => 'A',
            3, 4 => 'B',
            5, 6 => 'C',
            default => $schoolClass->phase ? strtoupper((string) $schoolClass->phase) : null,
        };
    }

    /**
     * @return array<int, int>
     */
    protected static function levelsForPhase(string $phase): array
    {
        return match (strtoupper($phase)) {
            'A' => [1, 2],
            'B' => [3, 4],
            'C' => [5, 6],
            default => [],
        };
    }
}
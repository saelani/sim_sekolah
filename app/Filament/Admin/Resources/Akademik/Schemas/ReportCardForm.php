<?php

namespace App\Filament\Admin\Resources\Akademik\Schemas;

use App\Models\Enrollment;
use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use Filament\Forms;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ReportCardForm
{
    public static function configure(Schema $form): Schema
    {
        return $form
            ->schema([
                Forms\Components\Select::make('enrollment_id')
                    ->label('Siswa / Rombel')
                    ->relationship(
                        name: 'enrollment',
                        titleAttribute: 'id',
                        modifyQueryUsing: function (Builder $query): Builder {
                            $user = Auth::user();

                            if (! $user) {
                                return $query->whereRaw('1 = 0');
                            }

                            $query->with(['student', 'schoolClass', 'academicYear']);

                            if (in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
                                return $query;
                            }

                            $teacherId = Teacher::query()
                                ->where('user_id', $user->id)
                                ->where('is_active', true)
                                ->value('id');

                            if (! $teacherId) {
                                return $query->whereRaw('1 = 0');
                            }

                            $taughtClassIds = TeacherSubjectClass::query()
                                ->where('teacher_id', $teacherId)
                                ->pluck('class_id')
                                ->filter()
                                ->unique()
                                ->values();

                            return $query->whereHas('schoolClass', function (Builder $classQuery) use ($teacherId, $taughtClassIds): void {
                                $classQuery->where(function (Builder $q) use ($teacherId, $taughtClassIds): void {
                                    $q->where('teacher_id', $teacherId);

                                    if ($taughtClassIds->isNotEmpty()) {
                                        $q->orWhereIn('id', $taughtClassIds);
                                    }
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

                Forms\Components\TextInput::make('sick')
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->label('Sakit (Hari)'),

                Forms\Components\TextInput::make('permission')
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->label('Izin (Hari)'),

                Forms\Components\TextInput::make('unexcused')
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->label('Tanpa Keterangan (Hari)'),

                Forms\Components\Textarea::make('extracurricular_notes')
                    ->rows(3)
                    ->nullable()
                    ->label('Catatan Ekstrakurikuler'),

                Forms\Components\Textarea::make('teacher_notes')
                    ->rows(3)
                    ->nullable()
                    ->label('Catatan Guru'),

                Forms\Components\TextInput::make('height_weight')
                    ->maxLength(100)
                    ->nullable()
                    ->label('Tinggi & Berat Badan'),

                Forms\Components\Textarea::make('health_notes')
                    ->rows(3)
                    ->nullable()
                    ->label('Catatan Kesehatan'),

                Forms\Components\Toggle::make('is_promoted')
                    ->label('Naik Kelas / Dilanjutkan'),

                Forms\Components\Toggle::make('is_locked')
                    ->default(false)
                    ->label('Dikunci'),

                Forms\Components\TextInput::make('place_date_printed')
                    ->maxLength(150)
                    ->nullable()
                    ->label('Tempat Tanggal Cetak'),

                Forms\Components\TextInput::make('printed_at')
                    ->maxLength(150)
                    ->nullable()
                    ->label('Dicetak Pada'),
            ]);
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
}
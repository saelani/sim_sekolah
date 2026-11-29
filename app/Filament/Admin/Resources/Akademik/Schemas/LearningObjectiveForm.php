<?php

namespace App\Filament\Admin\Resources\Akademik\Schemas;

use App\Models\SchoolClass;
use App\Models\Teacher;
use Filament\Forms;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class LearningObjectiveForm
{
    public static function configure(Schema $form): Schema
    {
        return $form
            ->schema([
                Select::make('class_id')
                    ->relationship('schoolClass', 'name')
                    ->searchable()
                    ->preload()
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $set('subject_id', null);
                        $set('sumative_scope_id', null);

                        if (blank($state)) {
                            $set('phase', null);
                            $set('level', null);
                            return;
                        }

                        $schoolClass = SchoolClass::query()->find($state);
                        $phase = static::resolvePhaseFromClass($schoolClass);
                        $level = $schoolClass?->level;

                        $set('phase', $phase);
                        $set('level', $level);
                    })
                    ->afterStateHydrated(function ($state, Set $set): void {
                        if (blank($state)) {
                            return;
                        }

                        $schoolClass = SchoolClass::query()->find($state);
                        $set('phase', static::resolvePhaseFromClass($schoolClass));
                        $set('level', $schoolClass?->level);
                    })
                    ->nullable()
                    ->label('Kelas'),

                Forms\Components\Hidden::make('level')
                    ->dehydrated(),

                Select::make('phase')
                    ->options([
                        'A' => 'Fase A (Kelas 1–2)',
                        'B' => 'Fase B (Kelas 3–4)',
                        'C' => 'Fase C (Kelas 5–6)',
                    ])
                    ->required()
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $set('subject_id', null);
                        $set('sumative_scope_id', null);

                        $levels = static::levelsForPhase((string) $state);
                        if (! empty($levels)) {
                            $set('level', $levels[0]);
                        }
                    })
                    ->disabled(fn (Get $get): bool => filled($get('class_id')))
                    ->dehydrated()
                    ->label('Fase'),

                Select::make('teacher_id')
                    ->relationship(
                        name: 'teacher',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query): Builder {
                            $user = Auth::user();

                            if (! $user) {
                                return $query->whereRaw('1 = 0');
                            }

                            if (in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
                                return $query->where('is_active', true)->orderBy('name');
                            }

                            // Guru hanya melihat dirinya sendiri, tidak semua guru
                            return $query->where('user_id', $user->id)
                                ->where('is_active', true);
                        }
                    )
                    ->default(function () {
                        $user = Auth::user();
                        if (! $user || in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
                            return null;
                        }

                        return Teacher::query()
                            ->where('user_id', $user->id)
                            ->where('is_active', true)
                            ->value('id');
                    })
                    ->required(function (): bool {
                        $user = Auth::user();
                        return ! in_array($user?->role ?? null, ['admin', 'headmaster'], true);
                    })
                    ->disabled(function (): bool {
                        $user = Auth::user();
                        return ! in_array($user?->role ?? null, ['admin', 'headmaster'], true);
                    })
                    ->dehydrated()
                    ->searchable()
                    ->preload()
                    ->label('Guru'),

                Select::make('subject_id')
                    ->relationship(
                        name: 'subject',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query, Get $get): Builder {
                            $user = Auth::user();
                            $classId = $get('class_id') ? (int) $get('class_id') : null;
                            $selectedTeacherId = $get('teacher_id') ? (int) $get('teacher_id') : null;
                            $phase = $get('phase');

                            if (! $user) {
                                return $query->whereRaw('1 = 0');
                            }

                            $isPrivileged = in_array($user->role ?? null, ['admin', 'headmaster'], true);

                            if (! $isPrivileged) {
                                $teacherId = Teacher::query()
                                    ->where('user_id', $user->id)
                                    ->where('is_active', true)
                                    ->value('id');

                                if (! $teacherId) {
                                    return $query->whereRaw('1 = 0');
                                }

                                $query->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($teacherId, $classId): void {
                                    $tsc->where('teacher_id', $teacherId);

                                    if ($classId) {
                                        $tsc->where('class_id', $classId);
                                    }
                                });
                            } else {
                                if ($selectedTeacherId || $classId) {
                                    $query->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($selectedTeacherId, $classId): void {
                                        if ($selectedTeacherId) {
                                            $tsc->where('teacher_id', $selectedTeacherId);
                                        }
                                        if ($classId) {
                                            $tsc->where('class_id', $classId);
                                        }
                                    });
                                }
                            }

                            if ($phase) {
                                $levels = static::levelsForPhase($phase);

                                $query->whereHas('teacherSubjectClasses.schoolClass', function (Builder $classQuery) use ($phase, $levels): void {
                                    if (! empty($levels)) {
                                        $classQuery->where(function (Builder $q) use ($phase, $levels): void {
                                            $q->whereIn('level', $levels)
                                                ->orWhere('phase', strtoupper($phase));
                                        });
                                    } else {
                                        $classQuery->where('phase', strtoupper($phase));
                                    }
                                });
                            }

                            return $query->orderBy('order_number')->orderBy('name');
                        }
                    )
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('sumative_scope_id', null))
                    ->searchable()
                    ->preload()
                    ->required()
                    ->label('Mapel'),

                Select::make('semester')
                    ->options([
                        '1' => 'Semester 1',
                        '2' => 'Semester 2',
                    ])
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('sumative_scope_id', null))
                    ->required()
                    ->label('Semester'),

                Select::make('sumative_scope_id')
                    ->relationship(
                        name: 'sumativeScope',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query, Get $get): Builder {
                            $user = Auth::user();
                            $subjectId = $get('subject_id');
                            $phase = $get('phase');
                            $semester = $get('semester');

                            $query
                                ->when($subjectId, fn (Builder $q) => $q->where('subject_id', $subjectId))
                                ->when($phase, fn (Builder $q) => $q->where('phase', strtoupper((string) $phase)))
                                ->when($semester, fn (Builder $q) => $q->where('semester', (string) $semester));

                            if ($user && ! in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
                                $teacherId = Teacher::query()
                                    ->where('user_id', $user->id)
                                    ->where('is_active', true)
                                    ->value('id');

                                if (! $teacherId) {
                                    return $query->whereRaw('1 = 0');
                                }

                                $query->where(function (Builder $q) use ($teacherId): void {
                                    $q->where('teacher_id', $teacherId)
                                        ->orWhereNull('teacher_id');
                                });
                            }

                            return $query;
                        }
                    )
                    ->searchable()
                    ->preload()
                    ->nullable()
                    ->label('Sumative Scope'),

                Forms\Components\TextInput::make('code')
                    ->required()
                    ->maxLength(20)
                    ->label('Kode'),

                Forms\Components\Textarea::make('description')
                    ->required()
                    ->rows(4)
                    ->label('Deskripsi'),
            ]);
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
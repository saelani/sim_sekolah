<?php

namespace App\Filament\Admin\Resources\Akademik\Schemas;

use App\Models\SchoolClass;
use App\Models\Teacher;
use Filament\Forms;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class P5ProjectForm
{
    public static function configure(Schema $form): Schema
    {
        return $form
            ->schema([
                Forms\Components\Select::make('teacher_id')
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

                Forms\Components\Select::make('academic_year_id')
                    ->relationship('academicYear', 'year')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->label('Tahun Ajaran'),

                Forms\Components\Select::make('class_ref')
                    ->label('Acuan Kelas (Otomatis Isi Fase)')
                    ->options(function () {
                        return SchoolClass::query()
                            ->orderBy('level')
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(function (SchoolClass $class): array {
                                $phase = static::resolvePhaseFromClass($class) ?? '-';
                                return [
                                    $class->id => "{$class->name} (Kelas {$class->level} — Fase {$phase})",
                                ];
                            });
                    })
                    ->live()
                    ->afterStateHydrated(function ($state, Set $set, Get $get): void {
                        if (blank($state)) {
                            // Jika record lama sudah punya phase tapi class_ref kosong, cocokkan class_ref pertama di fase tersebut
                            $currentPhase = $get('phase');
                            if (filled($currentPhase)) {
                                $levels = static::levelsForPhase((string) $currentPhase);
                                $matchedClass = SchoolClass::query()
                                    ->whereIn('level', $levels)
                                    ->orderBy('level')
                                    ->first();

                                if ($matchedClass) {
                                    $set('class_ref', $matchedClass->id);
                                    $set('phase', static::resolvePhaseFromClass($matchedClass));
                                }
                            }
                            return;
                        }

                        $schoolClass = SchoolClass::query()->find($state);
                        if ($phase = static::resolvePhaseFromClass($schoolClass)) {
                            $set('phase', $phase);
                        }
                    })
                    ->afterStateUpdated(function ($state, Set $set): void {
                        if (blank($state)) {
                            return;
                        }

                        $schoolClass = SchoolClass::query()->find($state);
                        $phase = static::resolvePhaseFromClass($schoolClass);

                        if ($phase) {
                            $set('phase', $phase);
                        }
                    })
                    ->dehydrated(false)
                    ->searchable()
                    ->preload()
                    ->nullable(),

                Forms\Components\Select::make('phase')
                    ->options([
                        'A' => 'Fase A (Kelas 1–2)',
                        'B' => 'Fase B (Kelas 3–4)',
                        'C' => 'Fase C (Kelas 5–6)',
                    ])
                    ->default(function () {
                        $firstClass = SchoolClass::query()->orderBy('level')->first();
                        return static::resolvePhaseFromClass($firstClass) ?? 'A';
                    })
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set, Get $get): void {
                        if (blank($state)) {
                            return;
                        }

                        $levels = static::levelsForPhase((string) $state);
                        $currentClassId = $get('class_ref');

                        if ($currentClassId) {
                            $currentClass = SchoolClass::query()->find($currentClassId);
                            if ($currentClass && in_array((int) $currentClass->level, $levels, true)) {
                                return;
                            }
                        }

                        $matchedClass = SchoolClass::query()
                            ->whereIn('level', $levels)
                            ->orderBy('level')
                            ->first();

                        $set('class_ref', $matchedClass?->id);
                    })
                    ->disabled(fn (Get $get): bool => filled($get('class_ref')))
                    ->dehydrated()
                    ->required()
                    ->label('Fase'),

                Forms\Components\TextInput::make('theme')
                    ->required()
                    ->maxLength(255)
                    ->label('Tema'),

                Forms\Components\TextInput::make('title')
                    ->required()
                    ->maxLength(255)
                    ->label('Judul'),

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
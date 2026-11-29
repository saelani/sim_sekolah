<?php

namespace App\Filament\Admin\Resources\Materials\Schemas;

use App\Models\SchoolClass;
use Filament\Forms;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class MaterialForm
{
    public static function configure(Schema $form): Schema
    {
        return $form
            ->schema([
                Forms\Components\Select::make('class_id')
                    ->relationship('schoolClass', 'name')
                    ->nullable()
                    ->searchable()
                    ->preload()
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $set('subject_id', null);
                        $set('learning_objective_id', null);

                        if (blank($state)) {
                            $set('phase', null);
                            return;
                        }

                        $schoolClass = SchoolClass::query()->find($state);
                        $set('phase', static::resolvePhaseFromClass($schoolClass));
                    })
                    ->afterStateHydrated(function ($state, Set $set): void {
                        if (blank($state)) {
                            return;
                        }

                        $schoolClass = SchoolClass::query()->find($state);
                        $set('phase', static::resolvePhaseFromClass($schoolClass));
                    })
                    ->label('Kelas'),

                Forms\Components\Select::make('phase')
                    ->options([
                        'A' => 'Fase A (Kelas 1–2)',
                        'B' => 'Fase B (Kelas 3–4)',
                        'C' => 'Fase C (Kelas 5–6)',
                    ])
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('subject_id', null);
                        $set('learning_objective_id', null);
                    })
                    ->disabled(fn (Get $get): bool => filled($get('class_id')))
                    ->dehydrated(false) // ubah ke true jika tabel materials sudah punya kolom `phase`
                    ->label('Fase'),

                Forms\Components\Select::make('subject_id')
                    ->relationship(
                        name: 'subject',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query, Get $get): Builder {
                            $user = Auth::user();
                            $classId = $get('class_id') ? (int) $get('class_id') : null;
                            $phase = $get('phase');

                            if (! $user) {
                                return $query->whereRaw('1 = 0');
                            }

                            $isPrivileged = in_array($user->role ?? null, ['admin', 'headmaster'], true);

                            if (! $isPrivileged) {
                                $query->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($user, $classId): void {
                                    $tsc->whereHas('teacher', function (Builder $teacher) use ($user): void {
                                        $teacher->where('user_id', $user->id)
                                            ->where('is_active', true);
                                    });

                                    if ($classId) {
                                        $tsc->where('class_id', $classId);
                                    }
                                });
                            } elseif ($classId) {
                                $query->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($classId): void {
                                    $tsc->where('class_id', $classId);
                                });
                            }

                            if ($phase) {
                                $levels = static::levelsForPhase((string) $phase);

                                $query->whereHas('teacherSubjectClasses.schoolClass', function (Builder $classQuery) use ($phase, $levels): void {
                                    if (! empty($levels)) {
                                        $classQuery->where(function (Builder $q) use ($phase, $levels): void {
                                            $q->whereIn('level', $levels)
                                                ->orWhere('phase', strtoupper((string) $phase));
                                        });
                                    } else {
                                        $classQuery->where('phase', strtoupper((string) $phase));
                                    }
                                });
                            }

                            return $query->orderBy('order_number')->orderBy('name');
                        }
                    )
                    ->required()
                    ->searchable()
                    ->preload()
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('learning_objective_id', null))
                    ->label('Mapel'),

                Forms\Components\Select::make('learning_objective_id')
                    ->relationship(
                        name: 'learningObjective',
                        titleAttribute: 'description',
                        modifyQueryUsing: function (Builder $query, Get $get): Builder {
                            $subjectId = $get('subject_id');
                            $phase = $get('phase');

                            if (! $subjectId) {
                                return $query->whereRaw('1 = 0');
                            }

                            $query->where('subject_id', $subjectId);

                            if ($phase) {
                                $levels = static::levelsForPhase((string) $phase);

                                $query->where(function (Builder $q) use ($phase, $levels): void {
                                    $q->where('phase', strtoupper((string) $phase));

                                    if (! empty($levels)) {
                                        $q->orWhereIn('level', $levels);
                                    }
                                });
                            }

                            return $query;
                        }
                    )
                    ->nullable()
                    ->searchable()
                    ->preload()
                    ->label('Learning Objective'),

                Forms\Components\TextInput::make('title')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (?string $state, Set $set) => $set('slug', Str::slug((string) $state)))
                    ->label('Judul'),

                Forms\Components\TextInput::make('slug')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->label('Slug'),

                Forms\Components\Select::make('user_id')
                    ->relationship(
                        name: 'user',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query, Get $get): Builder {
                            $user = Auth::user();
                            $subjectId = $get('subject_id') ? (int) $get('subject_id') : null;
                            $classId = $get('class_id') ? (int) $get('class_id') : null;

                            if (! $user) {
                                return $query->whereRaw('1 = 0');
                            }

                            // Untuk guru biasa: hanya user/guru yang sedang login
                            if (! in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
                                return $query->whereKey($user->id);
                            }

                            // Untuk admin/headmaster: tampilkan user yang terikat dengan guru pengampu
                            // (disaring sesuai mapel/kelas jika sudah dipilih)
                            return $query->whereHas('teacher', function (Builder $teacherQuery) use ($subjectId, $classId): void {
                                $teacherQuery->where('is_active', true);

                                if ($subjectId || $classId) {
                                    $teacherQuery->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($subjectId, $classId): void {
                                        if ($subjectId) {
                                            $tsc->where('subject_id', $subjectId);
                                        }
                                        if ($classId) {
                                            $tsc->where('class_id', $classId);
                                        }
                                    });
                                }
                            })->orderBy('name');
                        }
                    )
                    ->default(fn () => Auth::id())
                    ->required()
                    ->disabled(fn () => ! in_array(Auth::user()?->role ?? null, ['admin', 'headmaster'], true))
                    ->dehydrated()
                    ->searchable()
                    ->preload()
                    ->label('Pembuat (Guru Pengampu)'),

                Forms\Components\Select::make('type')
                    ->options([
                        'text'         => 'Text',
                        'pdf'          => 'PDF',
                        'image'        => 'Image',
                        'link_youtube' => 'Link YouTube',
                    ])
                    ->nullable()
                    ->searchable()
                    ->live()
                    ->label('Tipe'),

                Forms\Components\Textarea::make('content')
                    ->rows(8)
                    ->nullable()
                    ->label('Konten'),

                Forms\Components\FileUpload::make('file_path')
                    ->label('File Materi (Gambar / PDF)')
                    ->disk('public')
                    ->directory('materials')
                    ->acceptedFileTypes([
                        'application/pdf',
                        'image/jpeg',
                        'image/png',
                        'image/webp',
                    ])
                    ->maxSize(10240)
                    ->downloadable()
                    ->openable()
                    ->nullable()
                    ->visible(fn (Get $get): bool => in_array($get('type'), ['pdf', 'image'], true)),

                Forms\Components\TextInput::make('external_url')
                    ->nullable()
                    ->maxLength(255)
                    ->visible(fn (Get $get): bool => $get('type') === 'link_youtube')
                    ->label('External URL'),

                Forms\Components\Toggle::make('is_active')
                    ->required()
                    ->default(true)
                    ->label('Aktif'),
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
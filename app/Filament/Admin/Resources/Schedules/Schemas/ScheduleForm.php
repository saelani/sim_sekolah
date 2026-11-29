<?php

namespace App\Filament\Admin\Resources\Schedules\Schemas;

use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use Filament\Forms;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ScheduleForm
{
    public static function configure(Schema $form): Schema
    {
        return $form
            ->schema([
                Select::make('class_id')
                    ->relationship(
                        name: 'schoolClass',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query): Builder {
                            $user = Auth::user();

                            if (! $user) {
                                return $query->whereRaw('1 = 0');
                            }

                            if (! static::isAdminOrHeadmaster($user)) {
                                $teacherId = static::resolveTeacherId($user);
                                if (! $teacherId) {
                                    return $query->whereRaw('1 = 0');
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

                            return $query->orderBy('level')->orderBy('name');
                        }
                    )
                    ->getOptionLabelFromRecordUsing(function (SchoolClass $record): string {
                        $phase = static::resolvePhaseFromClass($record);
                        $suffix = $phase ? " — Fase {$phase}" : '';

                        return "{$record->name}{$suffix}";
                    })
                    ->searchable()
                    ->preload()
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
                            return;
                        }

                        $schoolClass = SchoolClass::query()->find($state);
                        $set('phase', static::resolvePhaseFromClass($schoolClass));
                    })
                    ->required()
                    ->label('Kelas'),

                // Field tampilan fase otomatis (tampil jika kolom/state phase dipakai di form/model)
                Select::make('phase')
                    ->options([
                        'A' => 'Fase A (Kelas 1–2)',
                        'B' => 'Fase B (Kelas 3–4)',
                        'C' => 'Fase C (Kelas 5–6)',
                    ])
                    ->disabled()
                    ->dehydrated(false) // ubah ke true jika tabel jadwal sudah punya kolom `phase`
                    ->label('Fase (Otomatis)'),

                Select::make('subject_id')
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

                            $isPrivileged = static::isAdminOrHeadmaster($user);

                            if (! $isPrivileged) {
                                $teacherId = static::resolveTeacherId($user);
                                if (! $teacherId) {
                                    return $query->whereRaw('1 = 0');
                                }

                                $query->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($teacherId, $classId): void {
                                    $tsc->where('teacher_id', $teacherId);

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
                    ->required()
                    ->searchable()
                    ->preload()
                    ->label('Mapel'),

                Select::make('day_name')
                    ->options([
                        'Senin' => 'Senin',
                        'Selasa' => 'Selasa',
                        'Rabu' => 'Rabu',
                        'Kamis' => 'Kamis',
                        'Jumat' => 'Jumat',
                        'Sabtu' => 'Sabtu',
                    ])
                    ->searchable()
                    ->required()
                    ->label('Hari'),

                Forms\Components\TimePicker::make('start_time')
                    ->required()
                    ->label('Waktu Mulai'),

                Forms\Components\TimePicker::make('end_time')
                    ->required()
                    ->label('Waktu Selesai'),

                Forms\Components\TextInput::make('room_name')
                    ->nullable()
                    ->maxLength(255)
                    ->label('Ruangan'),
            ]);
    }

    protected static function resolveTeacherId($user): ?int
    {
        if (! $user) {
            return null;
        }

        return Teacher::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->value('id');
    }

    protected static function isAdminOrHeadmaster($user): bool
    {
        if (! $user) {
            return false;
        }

        if ((bool) ($user->is_admin ?? false)) {
            return true;
        }

        $role = strtolower((string) ($user->role ?? $user->role_type ?? ''));
        if (in_array($role, ['admin', 'headmaster', 'super_admin'], true)) {
            return true;
        }

        $teacherId = static::resolveTeacherId($user);
        if ($teacherId) {
            $teacherRole = strtolower((string) (Teacher::query()->whereKey($teacherId)->value('role_type') ?? ''));
            if (in_array($teacherRole, ['admin', 'headmaster', 'super_admin'], true)) {
                return true;
            }
        }

        return false;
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
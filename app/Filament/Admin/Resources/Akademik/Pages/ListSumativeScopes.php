<?php

namespace App\Filament\Admin\Resources\Akademik\Pages;

use App\Filament\Admin\Resources\Akademik\SumativeScopeResource;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ListSumativeScopes extends ListRecords
{
    protected static string $resource = SumativeScopeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),

            Action::make('printPdf')
                ->label('Cetak Laporan Lingkup Materi')
                ->icon('heroicon-o-printer')
                ->color('success')
                ->form([
                    Select::make('class_id')
                        ->label('Kelas (Opsional)')
                        ->options(fn (): array => static::schoolClassOptions())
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
                        ->nullable(),

                    Select::make('phase')
                        ->label('Fase')
                        ->options(function (Get $get): array {
                            $allPhases = [
                                'A' => 'Fase A (Kelas 1–2)',
                                'B' => 'Fase B (Kelas 3–4)',
                                'C' => 'Fase C (Kelas 5–6)',
                            ];

                            if (filled($get('class_id')) || static::isAdminOrHeadmaster()) {
                                return $allPhases;
                            }

                            $allowed = static::allowedPhasesForTeacher();

                            return empty($allowed)
                                ? $allPhases
                                : array_intersect_key($allPhases, array_flip($allowed));
                        })
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('subject_id', null))
                        ->disabled(fn (Get $get): bool => filled($get('class_id')))
                        ->dehydrated(),

                    Select::make('subject_id')
                        ->label('Mata Pelajaran')
                        ->options(fn (Get $get): array => static::taughtSubjectOptions($get('class_id'), $get('phase')))
                        ->required()
                        ->searchable()
                        ->preload(),

                    Select::make('semester')
                        ->label('Semester')
                        ->options([
                            '1' => 'Semester 1 (Ganjil)',
                            '2' => 'Semester 2 (Genap)',
                        ]),
                ])
                ->action(function (array $data) {
                    $schoolClass = ! empty($data['class_id'])
                        ? SchoolClass::query()->find($data['class_id'])
                        : null;
                    $phase = $data['phase'] ?? static::resolvePhaseFromClass($schoolClass);

                    // Redirect ke route preview PDF Sumative Scope dengan parameter filter
                    $url = route('pdf.sumative-scope.preview', [
                        'class_id'   => $data['class_id'] ?? null,
                        'subject_id' => $data['subject_id'],
                        'phase'      => $phase,
                        'semester'   => $data['semester'] ?? null,
                    ]);

                    return $this->js("window.open('{$url}', '_blank');");
                }),
        ];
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
        if (in_array($role, ['admin', 'headmaster', 'super_admin'], true)) {
            return true;
        }

        $teacherId = static::currentTeacherId();
        if ($teacherId) {
            $teacherRole = strtolower((string) (Teacher::query()->whereKey($teacherId)->value('role_type') ?? ''));
            if (in_array($teacherRole, ['admin', 'headmaster', 'super_admin'], true)) {
                return true;
            }
        }

        return false;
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
     * @return array<int, string>
     */
    protected static function allowedPhasesForTeacher(): array
    {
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

        return SchoolClass::query()
            ->where(function (Builder $q) use ($teacherId, $taughtClassIds): void {
                $q->where('teacher_id', $teacherId);
                if ($taughtClassIds->isNotEmpty()) {
                    $q->orWhereIn('id', $taughtClassIds);
                }
            })
            ->get()
            ->map(fn (SchoolClass $sc): ?string => static::resolvePhaseFromClass($sc))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<int|string, string>
     */
    protected static function taughtSubjectOptions(mixed $classId, mixed $phase): array
    {
        $user = Auth::user();
        if (! $user) {
            return [];
        }

        $query = Subject::query()->orderBy('order_number')->orderBy('name');

        if (! static::isAdminOrHeadmaster()) {
            $teacherId = static::currentTeacherId();
            if (! $teacherId) {
                return [];
            }

            $query->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($teacherId, $classId): void {
                $tsc->where('teacher_id', $teacherId);
                if (filled($classId)) {
                    $tsc->where('class_id', (int) $classId);
                }
            });
        } elseif (filled($classId)) {
            $query->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($classId): void {
                $tsc->where('class_id', (int) $classId);
            });
        }

        if (filled($phase)) {
            $levels = static::levelsForPhase((string) $phase);
            $phaseUpper = strtoupper((string) $phase);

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
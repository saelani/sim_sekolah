<?php

namespace App\Filament\Admin\Resources\Akademik\Pages;

use App\Exports\LearningObjectivesExport;
use App\Filament\Admin\Resources\Akademik\LearningObjectiveResource;
use App\Imports\LearningObjectivesImport;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\SumativeScope;
use App\Models\Teacher;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ListLearningObjectives extends ListRecords
{
    protected static string $resource = LearningObjectiveResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),

            Action::make('importExcel')
                ->label('Import TP')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('success')
                ->form([
                    Select::make('subject_id')
                        ->label('Mata Pelajaran')
                        ->options(fn (): array => static::taughtSubjectOptions())
                        ->searchable()
                        ->preload()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('sumative_scope_id', null))
                        ->required(),

                    Select::make('sumative_scope_id')
                        ->label('Bab / Lingkup Materi')
                        ->options(function (Get $get): array {
                            $subjectId = $get('subject_id');
                            $teacherId = static::currentTeacherId();

                            if (! $subjectId) {
                                return [];
                            }

                            return SumativeScope::query()
                                ->where('subject_id', $subjectId)
                                ->when($teacherId, fn (Builder $q) => $q->where(function (Builder $sub) use ($teacherId): void {
                                    $sub->where('teacher_id', $teacherId)
                                        ->orWhereNull('teacher_id');
                                }))
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all();
                        })
                        ->searchable()
                        ->preload()
                        ->live()
                        ->afterStateUpdated(function ($state, Set $set): void {
                            if (blank($state)) {
                                return;
                            }

                            $scope = SumativeScope::query()->find($state);
                            if ($scope && filled($scope->semester)) {
                                $set('semester', (string) $scope->semester);
                            }
                        })
                        ->required(),

                    Select::make('level')
                        ->label('Kelas / Tingkat')
                        ->options(fn (): array => static::levelOptions())
                        ->live()
                        ->afterStateHydrated(function ($state, Set $set): void {
                            if (blank($state)) {
                                return;
                            }

                            $set('phase', static::resolvePhaseFromLevel((int) $state));
                        })
                        ->afterStateUpdated(function ($state, Set $set): void {
                            if (blank($state)) {
                                $set('phase', null);
                                return;
                            }

                            $set('phase', static::resolvePhaseFromLevel((int) $state));
                        })
                        ->searchable()
                        ->preload()
                        ->required(),

                    Select::make('phase')
                        ->label('Fase')
                        ->options([
                            'A' => 'Fase A (Kelas 1–2)',
                            'B' => 'Fase B (Kelas 3–4)',
                            'C' => 'Fase C (Kelas 5–6)',
                        ])
                        ->required()
                        ->live()
                        ->disabled(fn (Get $get): bool => filled($get('level')))
                        ->dehydrated()
                        ->afterStateHydrated(function ($state, Set $set, Get $get): void {
                            $level = $get('level');
                            if (filled($level)) {
                                $set('phase', static::resolvePhaseFromLevel((int) $level));
                            }
                        }),

                    Select::make('semester')
                        ->label('Semester')
                        ->options([
                            '1' => 'Semester 1',
                            '2' => 'Semester 2',
                        ])
                        ->required(),

                    FileUpload::make('attachment')
                        ->label('File Excel / CSV')
                        ->helperText('Header kolom Excel wajib bernama "description". Kode TP digenerate otomatis.')
                        ->disk('local')
                        ->directory('imports')
                        ->maxSize(10240)
                        ->rules(['required', 'file', 'mimes:xlsx,xls,csv,txt'])
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $attachment = is_array($data['attachment'])
                        ? Arr::first($data['attachment'])
                        : $data['attachment'];

                    if (! $attachment) {
                        Notification::make()
                            ->title('File Tidak Ditemukan')
                            ->body('Silakan unggah file Excel terlebih dahulu.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $level = (int) $data['level'];
                    $phase = $data['phase'] ?? static::resolvePhaseFromLevel($level);
                    $filePath = Storage::disk('local')->path($attachment);

                    try {
                        Excel::import(
                            new LearningObjectivesImport(
                                (int) $data['subject_id'],
                                (int) $data['sumative_scope_id'],
                                (string) $phase,
                                $level,
                                (int) $data['semester']
                            ),
                            $filePath
                        );

                        Notification::make()
                            ->title('Import Selesai')
                            ->body('Data Tujuan Pembelajaran berhasil di-import.')
                            ->success()
                            ->send();
                    } catch (\Throwable $th) {
                        Notification::make()
                            ->title('Import Gagal!')
                            ->body('Terjadi kesalahan saat import: ' . $th->getMessage())
                            ->danger()
                            ->persistent()
                            ->send();
                    } finally {
                        if ($attachment && Storage::disk('local')->exists($attachment)) {
                            Storage::disk('local')->delete($attachment);
                        }
                    }
                }),

            Action::make('exportExcel')
                ->label('Export TP')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('warning')
                ->action(function () {
                    return Excel::download(
                        new LearningObjectivesExport(),
                        'Tujuan_Pembelajaran_' . date('Y-m-d') . '.xlsx'
                    );
                }),

            Action::make('printPdf')
                ->label('Cetak Laporan TP')
                ->icon('heroicon-o-printer')
                ->color('info')
                ->form([
                    Select::make('subject_id')
                        ->label('Mata Pelajaran')
                        ->options(fn (): array => static::taughtSubjectOptions())
                        ->required()
                        ->searchable()
                        ->preload(),

                    Select::make('level')
                        ->label('Kelas / Tingkat')
                        ->options(fn (): array => static::levelOptions())
                        ->live()
                        ->afterStateHydrated(function ($state, Set $set): void {
                            if (blank($state)) {
                                return;
                            }

                            $set('phase', static::resolvePhaseFromLevel((int) $state));
                        })
                        ->afterStateUpdated(function ($state, Set $set): void {
                            if (blank($state)) {
                                $set('phase', null);
                                return;
                            }

                            $set('phase', static::resolvePhaseFromLevel((int) $state));
                        })
                        ->searchable()
                        ->preload(),

                    Select::make('phase')
                        ->label('Fase')
                        ->options([
                            'A' => 'Fase A (Kelas 1–2)',
                            'B' => 'Fase B (Kelas 3–4)',
                            'C' => 'Fase C (Kelas 5–6)',
                        ])
                        ->live()
                        ->disabled(fn (Get $get): bool => filled($get('level')))
                        ->dehydrated()
                        ->afterStateHydrated(function ($state, Set $set, Get $get): void {
                            $level = $get('level');
                            if (filled($level)) {
                                $set('phase', static::resolvePhaseFromLevel((int) $level));
                            }
                        }),

                    Select::make('semester')
                        ->label('Semester')
                        ->options([
                            '1' => 'Semester 1',
                            '2' => 'Semester 2',
                        ]),
                ])
                ->action(function (array $data) {
                    $phase = $data['phase'] ?? (! empty($data['level']) ? static::resolvePhaseFromLevel((int) $data['level']) : null);

                    $url = route('learning-objective.preview', [
                        'subject_id' => $data['subject_id'],
                        'level'      => $data['level'] ?? null,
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

    /**
     * @return array<int|string, string>
     */
    protected static function taughtSubjectOptions(): array
    {
        $teacherId = static::currentTeacherId();

        if (! $teacherId) {
            return [];
        }

        return Subject::query()
            ->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($teacherId): void {
                $tsc->where('teacher_id', $teacherId);
            })
            ->orderBy('order_number')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected static function levelOptions(): array
    {
        $dbLevels = SchoolClass::query()
            ->whereNotNull('level')
            ->distinct()
            ->orderBy('level')
            ->pluck('level')
            ->mapWithKeys(fn ($level): array => [(string) $level => "Kelas {$level}"])
            ->all();

        return ! empty($dbLevels)
            ? $dbLevels
            : [
                '1' => 'Kelas 1',
                '2' => 'Kelas 2',
                '3' => 'Kelas 3',
                '4' => 'Kelas 4',
                '5' => 'Kelas 5',
                '6' => 'Kelas 6',
            ];
    }

    protected static function resolvePhaseFromLevel(int $level): ?string
    {
        return match ($level) {
            1, 2 => 'A',
            3, 4 => 'B',
            5, 6 => 'C',
            default => null,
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
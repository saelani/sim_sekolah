<?php

namespace App\Filament\Admin\Resources\Akademik\Tables;

use App\Models\Teacher;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class FinalScoreTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                $teacherId = static::currentTeacherId();

                if (! $teacherId) {
                    return $query->whereRaw('1 = 0');
                }

                $query->with(['enrollment.student', 'enrollment.schoolClass', 'subject']);

                return $query->whereHas('subject.teacherSubjectClasses', function (Builder $tsc) use ($teacherId): void {
                    $tsc->where('teacher_id', $teacherId);
                });
            })
            ->columns([
                Tables\Columns\TextColumn::make('enrollment.student.name')
                    ->label('Siswa')
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return $query
                            ->leftJoin('acad_enrollments', 'grade_final_scores.enrollment_id', '=', 'acad_enrollments.id')
                            ->leftJoin('acad_students', 'acad_enrollments.student_id', '=', 'acad_students.id')
                            ->orderBy('acad_students.name', $direction)
                            ->select('grade_final_scores.*');
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('enrollment.student', function (Builder $q) use ($search): void {
                            $q->where('name', 'like', "%{$search}%")
                                ->orWhere('nis', 'like', "%{$search}%")
                                ->orWhere('nisn', 'like', "%{$search}%");
                        });
                    }),

                Tables\Columns\TextColumn::make('enrollment.schoolClass.name')
                    ->label('Kelas')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('phase')
                    ->label('Fase')
                    ->state(fn ($record): ?string => static::resolvePhaseFromRecord($record))
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'A' => 'Fase A (Kls 1–2)',
                        'B' => 'Fase B (Kls 3–4)',
                        'C' => 'Fase C (Kls 5–6)',
                        default => '-',
                    })
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'A' => 'info',
                        'B' => 'warning',
                        'C' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('subject.name')
                    ->label('Mapel')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('formative_avg')
                    ->label('Rata-rata Formatif')
                    ->numeric(decimalPlaces: 2)
                    ->sortable(),

                Tables\Columns\TextColumn::make('sumative_slm_avg')
                    ->label('Rata-rata Sumatif SLM')
                    ->numeric(decimalPlaces: 2)
                    ->sortable(),

                Tables\Columns\TextColumn::make('sumative_sas')
                    ->label('Rata-rata Sumatif SAS')
                    ->numeric(decimalPlaces: 2)
                    ->sortable(),

                Tables\Columns\TextColumn::make('final_score')
                    ->label('Nilai Akhir')
                    ->numeric(decimalPlaces: 2)
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('phase')
                    ->label('Fase')
                    ->options([
                        'A' => 'Fase A (Kelas 1–2)',
                        'B' => 'Fase B (Kelas 3–4)',
                        'C' => 'Fase C (Kelas 5–6)',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $phase = $data['value'] ?? null;

                        if (blank($phase)) {
                            return $query;
                        }

                        $phaseUpper = strtoupper((string) $phase);
                        $levels = match ($phaseUpper) {
                            'A' => [1, 2],
                            'B' => [3, 4],
                            'C' => [5, 6],
                            default => [],
                        };

                        return $query->whereHas('enrollment.schoolClass', function (Builder $classQuery) use ($phaseUpper, $levels): void {
                            if (! empty($levels)) {
                                $classQuery->where(function (Builder $q) use ($phaseUpper, $levels): void {
                                    $q->whereIn('level', $levels)
                                        ->orWhere('phase', $phaseUpper);
                                });
                            } else {
                                $classQuery->where('phase', $phaseUpper);
                            }
                        });
                    }),

                Tables\Filters\SelectFilter::make('subject_id')
                    ->label('Mapel')
                    ->relationship(
                        name: 'subject',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query): Builder {
                            $teacherId = static::currentTeacherId();

                            if (! $teacherId) {
                                return $query->whereRaw('1 = 0');
                            }

                            return $query->whereHas('teacherSubjectClasses', function (Builder $tsc) use ($teacherId): void {
                                $tsc->where('teacher_id', $teacherId);
                            })->orderBy('order_number')->orderBy('name');
                        }
                    )
                    ->searchable()
                    ->preload(),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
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

    protected static function resolvePhaseFromRecord(mixed $record): ?string
    {
        $schoolClass = $record->enrollment?->schoolClass;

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
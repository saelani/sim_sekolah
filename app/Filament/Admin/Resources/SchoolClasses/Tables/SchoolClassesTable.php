<?php

namespace App\Filament\Admin\Resources\SchoolClasses\Tables;

use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class SchoolClassesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                $user = Auth::user();

                if (! $user) {
                    return $query->whereRaw('1 = 0');
                }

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

                return $query->where(function (Builder $q) use ($teacherId, $taughtClassIds): void {
                    $q->where('teacher_id', $teacherId);

                    if ($taughtClassIds->isNotEmpty()) {
                        $q->orWhereIn('id', $taughtClassIds);
                    }
                });
            })
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('academicYear.year')
                    ->label('Tahun Ajaran')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('teacher.name')
                    ->label('Wali Kelas / Guru')
                    ->placeholder('-')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('level')
                    ->label('Tingkat')
                    ->formatStateUsing(fn ($state): string => filled($state) ? "Kelas {$state}" : '-')
                    ->sortable(),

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
                        'C' => 'success',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Diperbarui')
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

                        return $query->where(function (Builder $q) use ($phaseUpper, $levels): void {
                            if (! empty($levels)) {
                                $q->whereIn('level', $levels)
                                    ->orWhere('phase', $phaseUpper);
                            } else {
                                $q->where('phase', $phaseUpper);
                            }
                        });
                    }),

                Tables\Filters\SelectFilter::make('level')
                    ->label('Tingkat')
                    ->options([
                        1 => 'Kelas 1',
                        2 => 'Kelas 2',
                        3 => 'Kelas 3',
                        4 => 'Kelas 4',
                        5 => 'Kelas 5',
                        6 => 'Kelas 6',
                    ]),

                Tables\Filters\SelectFilter::make('academic_year_id')
                    ->label('Tahun Ajaran')
                    ->relationship('academicYear', 'year')
                    ->searchable()
                    ->preload(),
            ])
            ->actions([
                EditAction::make()
                    ->visible(function ($record): bool {
                        $user = Auth::user();
                        if (! $user) {
                            return false;
                        }
                        if (in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
                            return true;
                        }
                        $teacherId = Teacher::query()
                            ->where('user_id', $user->id)
                            ->where('is_active', true)
                            ->value('id');

                        return $teacherId !== null && (int) $record->teacher_id === (int) $teacherId;
                    }),

                DeleteAction::make()
                    ->visible(function ($record): bool {
                        $user = Auth::user();
                        if (! $user) {
                            return false;
                        }
                        if (in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
                            return true;
                        }
                        $teacherId = Teacher::query()
                            ->where('user_id', $user->id)
                            ->where('is_active', true)
                            ->value('id');

                        return $teacherId !== null && (int) $record->teacher_id === (int) $teacherId;
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    protected static function resolvePhaseFromRecord(mixed $record): ?string
    {
        if (filled($record->level)) {
            return match ((int) $record->level) {
                1, 2 => 'A',
                3, 4 => 'B',
                5, 6 => 'C',
                default => null,
            };
        }

        return filled($record->phase) ? strtoupper((string) $record->phase) : null;
    }
}
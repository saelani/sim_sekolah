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

class LearningObjectiveTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                $user = auth()->user();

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

                return $query->where(function (Builder $q) use ($teacherId): void {
                    $q->where('teacher_id', $teacherId)
                        ->orWhereHas('subject.teacherSubjectClasses', function (Builder $tsc) use ($teacherId): void {
                            $tsc->where('teacher_id', $teacherId);
                        });
                });
            })
            ->columns([
                Tables\Columns\TextColumn::make('subject.name')
                    ->label('Mapel')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('teacher.name')
                    ->label('Guru')
                    ->placeholder('-')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('sumativeScope.name')
                    ->label('Sumative Scope')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('phase')
                    ->label('Fase')
                    ->formatStateUsing(fn (?string $state, $record): string => match (strtoupper((string) ($state ?: static::phaseFromLevel($record->level ?? null)))) {
                        'A' => 'Fase A (Kls 1–2)',
                        'B' => 'Fase B (Kls 3–4)',
                        'C' => 'Fase C (Kls 5–6)',
                        default => '-',
                    })
                    ->badge()
                    ->color(fn (?string $state, $record): string => match (strtoupper((string) ($state ?: static::phaseFromLevel($record->level ?? null)))) {
                        'A' => 'info',
                        'B' => 'warning',
                        'C' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('level')
                    ->label('Kelas')
                    ->formatStateUsing(fn ($state): string => filled($state) ? "Kelas {$state}" : '-')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('semester')
                    ->label('Semester')
                    ->formatStateUsing(fn (?string $state): string => $state === '2' ? 'Semester 2' : 'Semester 1')
                    ->badge()
                    ->color(fn (?string $state): string => $state === '2' ? 'success' : 'primary')
                    ->sortable(),

                Tables\Columns\TextColumn::make('code')
                    ->label('Kode')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('description')
                    ->label('Deskripsi')
                    ->limit(60)
                    ->toggleable(isToggledHiddenByDefault: true),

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
                    ]),

                Tables\Filters\SelectFilter::make('level')
                    ->label('Kelas')
                    ->options([
                        1 => 'Kelas 1',
                        2 => 'Kelas 2',
                        3 => 'Kelas 3',
                        4 => 'Kelas 4',
                        5 => 'Kelas 5',
                        6 => 'Kelas 6',
                    ]),

                Tables\Filters\SelectFilter::make('semester')
                    ->label('Semester')
                    ->options([
                        '1' => 'Semester 1',
                        '2' => 'Semester 2',
                    ]),

                Tables\Filters\SelectFilter::make('subject_id')
                    ->label('Mapel')
                    ->relationship(
                        name: 'subject',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query): Builder {
                            $user = auth()->user();

                            if (! $user) {
                                return $query->whereRaw('1 = 0');
                            }

                            if (in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
                                return $query->orderBy('order_number')->orderBy('name');
                            }

                            $teacherId = Teacher::query()
                                ->where('user_id', $user->id)
                                ->where('is_active', true)
                                ->value('id');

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
                EditAction::make()
                    ->visible(function ($record): bool {
                        $user = auth()->user();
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
                        $user = auth()->user();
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

    protected static function phaseFromLevel(mixed $level): ?string
    {
        if (blank($level)) {
            return null;
        }

        return match ((int) $level) {
            1, 2 => 'A',
            3, 4 => 'B',
            5, 6 => 'C',
            default => null,
        };
    }
}
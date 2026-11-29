<?php

namespace App\Filament\Admin\Resources\Materials\Tables;

use App\Models\Teacher;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MaterialsTable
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

                return $query->where(function (Builder $q) use ($user, $teacherId): void {
                    $q->where('user_id', $user->id);

                    if ($teacherId) {
                        $q->orWhereHas('subject.teacherSubjectClasses', function (Builder $tsc) use ($teacherId): void {
                            $tsc->where('teacher_id', $teacherId);
                        });
                    }
                });
            })
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('Judul')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('slug')
                    ->label('Slug')
                    ->sortable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('subject.name')
                    ->label('Mapel')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('schoolClass.name')
                    ->label('Tingkat Kelas')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('phase_badge')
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

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Pembuat')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('type')
                    ->label('Tipe')
                    ->badge()
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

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
                            $q->whereHas('schoolClass', function (Builder $classQuery) use ($phaseUpper, $levels): void {
                                if (! empty($levels)) {
                                    $classQuery->whereIn('level', $levels)
                                        ->orWhere('phase', $phaseUpper);
                                } else {
                                    $classQuery->where('phase', $phaseUpper);
                                }
                            })->orWhereHas('learningObjective', function (Builder $loQuery) use ($phaseUpper, $levels): void {
                                $loQuery->where('phase', $phaseUpper);
                                if (! empty($levels)) {
                                    $loQuery->orWhereIn('level', $levels);
                                }
                            });
                        });
                    }),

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

                Tables\Filters\SelectFilter::make('type')
                    ->label('Tipe')
                    ->options([
                        'text'         => 'Text',
                        'pdf'          => 'PDF',
                        'image'        => 'Image',
                        'link_youtube' => 'Link YouTube',
                    ]),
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

                        return (int) $record->user_id === (int) $user->id;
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

                        return (int) $record->user_id === (int) $user->id;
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
        $level = $record->schoolClass?->level ?? $record->learningObjective?->level ?? null;

        if (filled($level)) {
            return match ((int) $level) {
                1, 2 => 'A',
                3, 4 => 'B',
                5, 6 => 'C',
                default => null,
            };
        }

        $phase = $record->schoolClass?->phase ?? $record->learningObjective?->phase ?? null;

        return filled($phase) ? strtoupper((string) $phase) : null;
    }
}